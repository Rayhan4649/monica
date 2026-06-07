<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Models\Vault;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TagController extends Controller
{
    /**
     * List all tags for the authenticated user's account, with usage count per tag.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Caching: Cache the response in Redis with a 10-minute TTL
        $cacheKey = "user_{$user->id}_tags_list";

        $tags = Cache::remember($cacheKey, 600, function () use ($user) {
            $vaultIds = $user->account->vaults()->pluck('id');

            return Tag::whereIn('vault_id', $vaultIds)
                ->withCount('contacts')
                ->get()
                ->map(function ($tag) {
                    return [
                        'id' => $tag->id,
                        'name' => $tag->name,
                        'slug' => $tag->slug,
                        'tag_category' => $tag->tag_category,
                        'color' => $tag->color,
                        'usage_count' => $tag->contacts_count,
                    ];
                });
        });

        return response()->json([
            'data' => $tags,
        ]);
    }

    /**
     * Create a new tag (name, optional category, optional color).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'tag_category' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:255',
            'vault_id' => 'required|exists:vaults,id',
        ]);

        // Ensure user has access to the vault
        $vault = $request->user()->account->vaults()->where('id', $validated['vault_id'])->firstOrFail();

        $tag = Tag::create([
            'vault_id' => $vault->id,
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name']),
            'tag_category' => $validated['tag_category'] ?? null,
            'color' => $validated['color'] ?? null,
        ]);

        $this->invalidateTagsCache($request->user());

        return response()->json([
            'data' => $tag,
        ], 201);
    }

    /**
     * Update a tag.
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'tag_category' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:255',
        ]);

        $vaultIds = $request->user()->account->vaults()->pluck('id');
        $tag = Tag::whereIn('vault_id', $vaultIds)->findOrFail($id);

        if (isset($validated['name'])) {
            $tag->name = $validated['name'];
            $tag->slug = Str::slug($validated['name']);
        }

        if (array_key_exists('tag_category', $validated)) {
            $tag->tag_category = $validated['tag_category'];
        }

        if (array_key_exists('color', $validated)) {
            $tag->color = $validated['color'];
        }

        $tag->save();

        $this->invalidateTagsCache($request->user());

        return response()->json([
            'data' => $tag,
        ]);
    }

    /**
     * Delete a tag.
     */
    public function destroy(Request $request, $id)
    {
        $vaultIds = $request->user()->account->vaults()->pluck('id');
        $tag = Tag::whereIn('vault_id', $vaultIds)->findOrFail($id);

        // Fetch contacts associated with this tag before detaching
        $contactIds = $tag->contacts()->pluck('contacts.id')->toArray();

        // Optionally reassign contacts to another tag
        if ($request->has('reassign_to_tag_id') && ! empty($contactIds)) {
            $reassignTag = Tag::whereIn('vault_id', $vaultIds)->findOrFail($request->input('reassign_to_tag_id'));
            $reassignTag->contacts()->syncWithoutDetaching($contactIds);
        }

        // Remove from all contacts
        $tag->contacts()->detach();

        $tag->delete();

        $this->invalidateTagsCache($request->user());

        return response()->json([
            'message' => 'Tag deleted successfully',
        ]);
    }

    /**
     * Helper to invalidate the user's tags cache.
     */
    private function invalidateTagsCache($user)
    {
        $cacheKey = "user_{$user->id}_tags_list";
        Cache::forget($cacheKey);
    }
}
