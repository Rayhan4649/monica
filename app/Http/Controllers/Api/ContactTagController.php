<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ContactTagController extends Controller
{
    /**
     * List contacts filtered by tags (AND logic — contact must have ALL specified tags)
     * GET /api/contacts?tags[]=1&tags[]=2
     */
    public function index(Request $request)
    {
        $vaultIds = $request->user()->account->vaults()->pluck('id');

        $query = Contact::whereIn('vault_id', $vaultIds);

        if ($request->has('tags') && is_array($request->input('tags'))) {
            $tagIds = array_unique(array_filter($request->input('tags')));

            if (! empty($tagIds)) {
                // Must work with pagination, must support existing filters, single SQL statement for filtering
                // Use whereHas to filter contacts having all tags
                $query->whereHas('tags', function ($q) use ($tagIds) {
                    $q->whereIn('tags.id', $tagIds);
                }, '=', count($tagIds));
            }
        }

        if ($request->has('sort')) {
            $sort = $request->input('sort');
            // Basic sort support
            $direction = 'asc';
            if (str_starts_with($sort, '-')) {
                $direction = 'desc';
                $sort = substr($sort, 1);
            }
            if ($sort === 'name') {
                $query->orderBy('first_name', $direction)
                    ->orderBy('last_name', $direction);
            } elseif (in_array($sort, ['first_name', 'last_name', 'nickname'])) {
                $query->orderBy($sort, $direction);
            }
        }

        $contacts = $query->paginate(15);

        return response()->json([
            'data' => $contacts->items(),
            'meta' => [
                'current_page' => $contacts->currentPage(),
                'last_page' => $contacts->lastPage(),
                'per_page' => $contacts->perPage(),
                'total' => $contacts->total(),
            ],
        ]);
    }

    /**
     * Attach tags to a contact (accepts array of tag IDs)
     * POST /api/contacts/:id/tags
     */
    public function store(Request $request, $id)
    {
        $validated = $request->validate([
            'tag_ids' => 'required|array',
            'tag_ids.*' => 'integer|exists:tags,id',
        ]);

        $vaultIds = $request->user()->account->vaults()->pluck('id');
        $contact = Contact::whereIn('vault_id', $vaultIds)->findOrFail($id);

        $contact->tags()->syncWithoutDetaching($validated['tag_ids']);

        $this->invalidateTagsCache($request->user());

        return response()->json([
            'message' => 'Tags attached successfully',
        ]);
    }

    /**
     * Detach a tag from a contact
     * DELETE /api/contacts/:id/tags/:tagId
     */
    public function destroy(Request $request, $id, $tagId)
    {
        $vaultIds = $request->user()->account->vaults()->pluck('id');
        $contact = Contact::whereIn('vault_id', $vaultIds)->findOrFail($id);

        // Ensure the tag belongs to the user's vault
        $tag = Tag::whereIn('vault_id', $vaultIds)->findOrFail($tagId);

        $contact->tags()->detach($tag->id);

        $this->invalidateTagsCache($request->user());

        return response()->json([
            'message' => 'Tag detached successfully',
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
