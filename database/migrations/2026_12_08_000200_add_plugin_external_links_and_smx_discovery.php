<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plugin-owned inventory links (e.g. Calix SMx OLT/ONT ids) and discovery source support.
 * Candidates from plugins key off plugin_external_id so they may share IPs (like CMR).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plugin_external_links', function (Blueprint $table) {
            $table->id();
            $table->string('plugin_id', 64);
            $table->string('external_id'); // plugin-scoped unique key (e.g. olt:name, ont:parent/serial)
            $table->string('kind', 32)->nullable(); // olt | ont | …
            $table->string('parent_external_id')->nullable();
            $table->foreignId('device_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('discovery_candidate_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('meta')->nullable();
            $table->timestamps();

            $table->unique(['plugin_id', 'external_id']);
            $table->index(['plugin_id', 'device_id']);
            $table->index(['plugin_id', 'discovery_candidate_id']);
        });

        Schema::table('discovery_candidates', function (Blueprint $table) {
            $table->string('plugin_external_id')->nullable()->after('cmr_device_id');
        });

        // Allow duplicate IPs for plugin-sourced candidates (same idea as CMR).
        DB::statement('DROP INDEX IF EXISTS discovery_candidates_scope_ip_unique');
        DB::statement('CREATE UNIQUE INDEX discovery_candidates_scope_ip_unique ON discovery_candidates ((COALESCE(agent_id, 0)), ip) WHERE cmr_device_id IS NULL AND plugin_external_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX discovery_candidates_plugin_external_id_unique ON discovery_candidates (plugin_external_id) WHERE plugin_external_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS discovery_candidates_plugin_external_id_unique');
        DB::statement('DROP INDEX IF EXISTS discovery_candidates_scope_ip_unique');
        DB::statement('CREATE UNIQUE INDEX discovery_candidates_scope_ip_unique ON discovery_candidates ((COALESCE(agent_id, 0)), ip) WHERE cmr_device_id IS NULL');

        Schema::table('discovery_candidates', function (Blueprint $table) {
            $table->dropColumn('plugin_external_id');
        });
        Schema::dropIfExists('plugin_external_links');
    }
};
