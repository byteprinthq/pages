<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Short addresses: /go/name. Only a number of presses is kept, nothing about who pressed.
        Schema::create('pagesx_links', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 64)->unique();
            $table->string('target', 1000);
            $table->boolean('live')->default(true);
            $table->unsignedBigInteger('presses')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pagesx_links');
    }
};
