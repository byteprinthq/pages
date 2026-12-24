<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pagesx_pages', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 12);
            $table->string('slug', 64)->unique();
            // What is being written. Visitors see the version, never this.
            $table->json('texts');
            $table->string('main', 10);
            $table->boolean('published')->default(false);
            $table->unsignedInteger('version')->nullable();
            $table->string('audience', 8)->default('all');
            $table->boolean('footer')->default(true);
            $table->boolean('menu')->default(false);
            $table->boolean('signin')->default(false);
            $table->boolean('noindex')->default(false);
            $table->boolean('dated')->default(true);
            $table->boolean('must')->default(false);
            // An agreement counts when it is for this version or a later one.
            $table->unsignedInteger('agree_from')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('pagesx_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('page_id')->constrained('pagesx_pages')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->json('texts');
            $table->string('main', 10);
            $table->boolean('asked')->default(false);
            $table->string('author')->nullable();
            $table->timestamp('created_at');
            $table->unique(['page_id', 'number']);
        });

        Schema::create('pagesx_agreements', function (Blueprint $table): void {
            $table->id();
            // Goes with the account. It stays when the page is removed: the address and title are kept in the row.
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedBigInteger('page_id')->nullable();
            $table->foreign('page_id')->references('id')->on('pagesx_pages')->nullOnDelete();
            $table->string('slug', 64);
            $table->string('title', 200);
            $table->unsignedInteger('version');
            $table->string('language', 10);
            $table->string('how', 8);
            $table->timestamp('agreed_at');
            $table->unique(['user_id', 'page_id', 'version']);
        });
    }

    public function down(): void
    {
        foreach (['agreements', 'versions', 'pages'] as $table) {
            Schema::dropIfExists("pagesx_$table");
        }
    }
};
