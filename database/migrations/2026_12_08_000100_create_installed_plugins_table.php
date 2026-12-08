<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Third-party (WordPress-style) plugins: installed on disk under storage/app/plugins/{id},
 * listed here, active only when `active` is true.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installed_plugins', function (Blueprint $table) {
            $table->string('id', 64)->primary(); // manifest id (kebab-case)
            $table->string('name');
            $table->string('version', 64);
            $table->text('description')->nullable();
            $table->boolean('active')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installed_plugins');
    }
};
