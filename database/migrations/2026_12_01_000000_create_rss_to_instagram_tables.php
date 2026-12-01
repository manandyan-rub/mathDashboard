<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feeds', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('url', 2048)->comment('RSS 2.0 or Atom feed URL');
            $table->string('locale', 8)->default('en');
            $table->string('body_selector')->nullable()->comment('CSS selector for the article body on the source page');
            $table->string('image_selector')->nullable()->comment('CSS selector for the main image on the source page');
            $table->boolean('active')->default(true);
            $table->timestamp('last_checked_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('feed_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_id')->constrained()->cascadeOnDelete();
            $table->string('guid', 512);
            $table->string('url', 2048);
            $table->string('title', 1024);
            $table->text('summary')->nullable();
            $table->longText('body')->nullable();
            $table->string('image_url', 2048)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['feed_id', 'guid']);
        });

        Schema::create('instagram_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('ig_user_id')->comment('Instagram professional account ID');
            $table->text('access_token');
            $table->string('username')->nullable();
            $table->string('brand')->nullable()->comment('Name shown on the post images');
            $table->timestamp('token_expires_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('layouts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->longText('template')->comment('HTML slide (468x585) with :title, :body, :brand, :image and {{image}}/{{no-image}}/{{body}}/{{overlay}}/{{no-overlay}} blocks');
            $table->boolean('grayscale')->default(true)->comment('Use the {{overlay}} (black-and-white) photo variant');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('feed_id')->constrained()->cascadeOnDelete();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('layout_id')->constrained()->restrictOnDelete();
            $table->boolean('auto_publish')->default(false);
            $table->text('caption_template');
            $table->string('hashtags', 1024)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feed_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('instagram_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('layout_id')->nullable()->constrained()->nullOnDelete();
            $table->text('caption');
            $table->string('slide_title', 500)->nullable()->comment('Text on the image; defaults to the item title');
            $table->text('slide_body')->nullable()->comment('Text on the image for layouts with :body');
            $table->string('image_path')->nullable();
            $table->string('status', 16)->index();
            $table->string('ig_media_id')->nullable();
            $table->string('permalink', 2048)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['feed_item_id', 'instagram_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
        Schema::dropIfExists('rules');
        Schema::dropIfExists('layouts');
        Schema::dropIfExists('instagram_accounts');
        Schema::dropIfExists('feed_items');
        Schema::dropIfExists('feeds');
    }
};
