 # Tag System with Filtering & Analytics

This repository contains the implementation of the Envobyte Technical Assignment for extending the Tag system in Monica.

## Approach & Assumptions

### 1. Database & Schema
- **Taggable Pivot Table:** Added a polymorphic `taggables` table so that `tags` can be linked not just to `contacts` but also to other models in the future (like activities or posts).
- **Tag Categories:** Added `tag_category` and `color` fields to the `tags` table to allow grouping and styling.
- **Flexible Polymorphic Key:** Defined `taggable_id` as a string (`VARCHAR(36)`) instead of a strict UUID column to remain fully compatible with models utilizing either UUIDs (like contacts) or integers (like posts or future activities), preventing database type errors on mixed databases.
- **Indexes:** Included indexes on the polymorphic columns (`taggable_id`, `taggable_type`) and a composite unique index (`tag_id`, `taggable_type`, `taggable_id`) to optimize tag lookups and prevent duplicate tagging. The unique index uses `taggable_type` before `taggable_id` to maximize prefix match index performance during tag lookup queries.

### 2. API Endpoints & Implementation
The new API endpoints strictly return a consistent JSON envelope `{"data": ...}`.
- Handled via `TagController` and `ContactTagController` in the `App\Http\Controllers\Api` namespace to segregate concerns.
- **AND Logic Filtering:** Accomplished within a single database query using Laravel's `whereHas` counting the matched tags `->whereHas('tags', callback, '=', count($tagIds))`. This avoids application-level loops and loads efficiently at scale. Duplicate tags inside the query are automatically sanitized and deduped before execution.
- **Optional Contact Reassignment:** Upon tag deletion (`DELETE /api/tags/:id`), contacts can optionally be reassigned to another tag by providing the query parameter `reassign_to_tag_id`.
- **Robust Sorting Support:** Existing filters like `?sort=name` or `?sort=-name` are mapped to SQL `first_name` and `last_name` orderings to prevent database syntax errors when sorting by virtual name attributes.

### 3. Caching Strategy
The `/api/tags` endpoint is heavily accessed to display tag options and usage counts. 
- **Cache Key Format:** `user_{$user->id}_tags_list` 
- **TTL:** 10 minutes (600 seconds) in Redis.
- **Invalidation Points:** The cache key is immediately forgotten (`Cache::forget`) upon:
  - Tag Creation (`POST /api/tags`)
  - Tag Update (`PUT /api/tags/:id`)
  - Tag Deletion (`DELETE /api/tags/:id`)
  - Tag Attachment to Contact (`POST /api/contacts/:id/tags`)
  - Tag Detachment from Contact (`DELETE /api/contacts/:id/tags/:tagId`)

### 4. Tests
All requirements are covered in `tests/Feature/TagSystemTest.php` ensuring tag creation, validation, cache invalidation, tagging contacts, AND filtering (with sorting), and safe deletion with optional reassignment.

## Trade-offs
- **API Architecture:** Placed the API controllers directly in the core `App\Http\Controllers\Api` space instead of Monica's deep Domain-driven folder structure for simplicity, but in a real-world scenario with Monica's specific architectural patterns, this would be refactored into the respective `App\Domains\...` folder.
- **Usage Count Counting:** We rely on Eloquent's `withCount('contacts')` which performs an aggregate query. For extreme scale, this might be better off updated incrementally or queued in background jobs rather than calculated dynamically per request, though the caching layer successfully mitigates standard load.
- **Coding Standards:** Formatted all modified files (along with the codebase) using Laravel Pint to ensure strict PSR-12 and Laravel coding standards are met.

