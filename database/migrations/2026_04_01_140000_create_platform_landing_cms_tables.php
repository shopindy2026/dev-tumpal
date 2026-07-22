<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_site_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('page_key')->unique();
            $table->string('page_type')->index();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('status')->default('draft');
            $table->boolean('is_enabled')->default(true);
            $table->json('locale_visibility_json')->nullable();
            $table->string('seo_title_id')->nullable();
            $table->string('seo_title_en')->nullable();
            $table->text('seo_description_id')->nullable();
            $table->text('seo_description_en')->nullable();
            $table->string('og_title_id')->nullable();
            $table->string('og_title_en')->nullable();
            $table->text('og_description_id')->nullable();
            $table->text('og_description_en')->nullable();
            $table->string('og_image')->nullable();
            $table->boolean('is_noindex')->default(false);
            $table->timestamp('draft_updated_at')->nullable();
            $table->foreignId('draft_updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('has_unpublished_changes')->default(false);
            $table->json('published_payload_json')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_site_sections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('platform_site_pages')->cascadeOnDelete();
            $table->string('section_type')->index();
            $table->string('section_key')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_enabled')->default(true);
            $table->json('draft_settings_json')->nullable();
            $table->json('published_settings_json')->nullable();
            $table->timestamps();

            $table->unique(['page_id', 'sort_order']);
            $table->index(['page_id', 'section_type']);
        });

        Schema::create('platform_site_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->string('group')->index();
            $table->string('value_type')->default('string');
            $table->longText('value')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('platform_faq_items', function (Blueprint $table): void {
            $table->id();
            $table->string('category');
            $table->string('faq_group')->nullable();
            $table->text('question_id');
            $table->text('question_en');
            $table->longText('answer_id');
            $table->longText('answer_en');
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_featured_home')->default(false);
            $table->boolean('is_featured_pricing')->default(false);
            $table->timestamps();

            $table->index(['category', 'sort_order']);
        });

        Schema::create('platform_navigation_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('location');
            $table->string('group_key');
            $table->string('label_id');
            $table->string('label_en');
            $table->text('description_id')->nullable();
            $table->text('description_en')->nullable();
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->unique(['location', 'group_key']);
        });

        Schema::create('platform_navigation_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained('platform_navigation_groups')->cascadeOnDelete();
            $table->string('label_id');
            $table->string('label_en');
            $table->string('url')->nullable();
            $table->string('page_reference')->nullable();
            $table->string('item_type')->default('url');
            $table->unsignedInteger('sort_order')->default(1);
            $table->boolean('is_enabled')->default(true);
            $table->timestamps();

            $table->unique(['group_id', 'sort_order']);
        });

        Schema::create('platform_testimonials', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('role_or_company');
            $table->text('quote_id');
            $table->text('quote_en');
            $table->string('image')->nullable();
            $table->string('brand_logo')->nullable();
            $table->string('link')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::create('platform_logo_items', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('logo_image')->nullable();
            $table->string('alt_text_id');
            $table->string('alt_text_en');
            $table->string('url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::create('platform_feature_cards', function (Blueprint $table): void {
            $table->id();
            $table->string('feature_key')->unique();
            $table->string('icon_or_image')->nullable();
            $table->string('title_id');
            $table->string('title_en');
            $table->text('body_id');
            $table->text('body_en');
            $table->string('cta_label_id')->nullable();
            $table->string('cta_label_en')->nullable();
            $table->string('cta_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_feature_cards');
        Schema::dropIfExists('platform_logo_items');
        Schema::dropIfExists('platform_testimonials');
        Schema::dropIfExists('platform_navigation_items');
        Schema::dropIfExists('platform_navigation_groups');
        Schema::dropIfExists('platform_faq_items');
        Schema::dropIfExists('platform_site_settings');
        Schema::dropIfExists('platform_site_sections');
        Schema::dropIfExists('platform_site_pages');
    }
};
