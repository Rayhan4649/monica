<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 1. Add tag_category column to the existing tags table
        Schema::table('tags', function (Blueprint $table) {
            if (! Schema::hasColumn('tags', 'tag_category')) {
                $table->string('tag_category')->nullable()->after('slug');
            }
            if (! Schema::hasColumn('tags', 'color')) {
                $table->string('color')->nullable()->after('tag_category');
            }
        });

        // 2. Create taggables table for polymorphic relation
        if (! Schema::hasTable('taggables')) {
            Schema::create('taggables', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
                $table->string('taggable_id', 36);
                $table->string('taggable_type');
                $table->timestamps();

                // Missing indexes for query patterns
                $table->index(['taggable_id', 'taggable_type']);
                $table->unique(['tag_id', 'taggable_type', 'taggable_id']);
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('taggables');

        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn(['tag_category', 'color']);
        });
    }
};
