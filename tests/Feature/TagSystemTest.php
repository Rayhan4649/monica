<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vault;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TagSystemTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected $vault;

    protected function setUp(): void
    {
        parent::setUp();

        $account = Account::factory()->create();
        $this->user = User::factory()->create(['account_id' => $account->id]);
        $this->vault = Vault::factory()->create(['account_id' => $account->id]);
        $this->user->vaults()->attach($this->vault->id, [
            'permission' => 1,
            'contact_id' => Contact::factory()->create(['vault_id' => $this->vault->id])->id,
        ]);
    }

    public function test_creating_a_tag_and_verifying_it_appears_in_tag_list()
    {
        Sanctum::actingAs($this->user);

        // Create tag
        $response = $this->postJson('/api/tags', [
            'name' => 'Work',
            'tag_category' => 'Professional',
            'vault_id' => $this->vault->id,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Work')
            ->assertJsonPath('data.tag_category', 'Professional');

        // Verify in tag list
        $listResponse = $this->getJson('/api/tags');
        $listResponse->assertStatus(200)
            ->assertJsonPath('data.0.name', 'Work');
    }

    public function test_attaching_two_tags_to_contact_and_filtering_by_both()
    {
        Sanctum::actingAs($this->user);

        $contact = Contact::factory()->create(['vault_id' => $this->vault->id]);
        $tag1 = Tag::factory()->create(['vault_id' => $this->vault->id, 'name' => 'T1']);
        $tag2 = Tag::factory()->create(['vault_id' => $this->vault->id, 'name' => 'T2']);

        // Attach tags
        $this->postJson("/api/contacts/{$contact->id}/tags", [
            'tag_ids' => [$tag1->id, $tag2->id],
        ])->assertStatus(200);

        $this->assertCount(2, $contact->fresh()->tags);

        // Filter by both tags
        $response = $this->getJson("/api/contacts?tags[]={$tag1->id}&tags[]={$tag2->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.0.id', $contact->id)
            ->assertJsonCount(1, 'data');
    }

    public function test_deleting_a_tag_attached_to_contacts()
    {
        Sanctum::actingAs($this->user);

        $contact = Contact::factory()->create(['vault_id' => $this->vault->id]);
        $tag = Tag::factory()->create(['vault_id' => $this->vault->id, 'name' => 'T1']);

        // Attach tag
        $contact->tags()->attach($tag->id);
        $this->assertCount(1, $contact->fresh()->tags);

        // Delete tag
        $this->deleteJson("/api/tags/{$tag->id}")->assertStatus(200);

        // Verify detach
        $this->assertCount(0, $contact->fresh()->tags);
        $this->assertDatabaseMissing('tags', ['id' => $tag->id]);
    }

    public function test_deleting_a_tag_and_reassigning_its_contacts_to_another_tag()
    {
        Sanctum::actingAs($this->user);

        $contact = Contact::factory()->create(['vault_id' => $this->vault->id]);
        $tagToDelete = Tag::factory()->create(['vault_id' => $this->vault->id, 'name' => 'DeleteMe']);
        $tagToReassign = Tag::factory()->create(['vault_id' => $this->vault->id, 'name' => 'KeepMe']);

        // Attach tag to delete
        $contact->tags()->attach($tagToDelete->id);
        $this->assertCount(1, $contact->fresh()->tags);

        // Delete tag and request reassignment
        $this->deleteJson("/api/tags/{$tagToDelete->id}?reassign_to_tag_id={$tagToReassign->id}")->assertStatus(200);

        // Verify contact is reassigned
        $freshContact = $contact->fresh();
        $this->assertCount(1, $freshContact->tags);
        $this->assertEquals($tagToReassign->id, $freshContact->tags->first()->id);
        $this->assertDatabaseMissing('tags', ['id' => $tagToDelete->id]);
    }

    public function test_filtering_contacts_by_tags_with_name_sorting()
    {
        Sanctum::actingAs($this->user);

        $tag = Tag::factory()->create(['vault_id' => $this->vault->id, 'name' => 'T1']);

        $contactB = Contact::factory()->create(['vault_id' => $this->vault->id, 'first_name' => 'Bob', 'last_name' => 'Smith']);
        $contactA = Contact::factory()->create(['vault_id' => $this->vault->id, 'first_name' => 'Alice', 'last_name' => 'Smith']);

        $contactA->tags()->attach($tag->id);
        $contactB->tags()->attach($tag->id);

        // Sort ascending
        $responseAsc = $this->getJson("/api/contacts?tags[]={$tag->id}&sort=name");
        $responseAsc->assertStatus(200);
        $this->assertEquals($contactA->id, $responseAsc->json('data.0.id'));
        $this->assertEquals($contactB->id, $responseAsc->json('data.1.id'));

        // Sort descending
        $responseDesc = $this->getJson("/api/contacts?tags[]={$tag->id}&sort=-name");
        $responseDesc->assertStatus(200);
        $this->assertEquals($contactB->id, $responseDesc->json('data.0.id'));
        $this->assertEquals($contactA->id, $responseDesc->json('data.1.id'));
    }

    public function test_cache_invalidation_on_tag_creation()
    {
        Sanctum::actingAs($this->user);

        $cacheKey = "user_{$this->user->id}_tags_list";

        // Call list to cache
        $this->getJson('/api/tags')->assertStatus(200);
        $this->assertTrue(Cache::has($cacheKey));

        // Create tag
        $this->postJson('/api/tags', [
            'name' => 'TestCache',
            'vault_id' => $this->vault->id,
        ])->assertStatus(201);

        // Verify cache is invalidated
        $this->assertFalse(Cache::has($cacheKey));
    }
}
