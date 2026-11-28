<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('geolocation_login_attempts')) {
            return;
        }

        Schema::create('geolocation_login_attempts', function (Blueprint $table) {
            $table->id();

            $table->nullableMorphs('authenticatable', 'geo_attempts_authenticatable');
            $table->string('guard')->nullable();
            $table->boolean('successful')->default(false);
            $table->boolean('blocked')->default(false);

            $table->string('identifier_hash', 64)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->char('continent_code', 2)->nullable();
            $table->string('city')->nullable();
            $table->string('region')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('device_fingerprint', 64)->nullable();
            $table->text('user_agent')->nullable();

            $table->unsignedSmallInteger('risk_score')->nullable();
            $table->string('risk_level', 16)->nullable();
            $table->json('reasons')->nullable();
            $table->json('properties')->nullable();

            $table->timestamps();

            $table->index(['authenticatable_type', 'authenticatable_id', 'created_at'], 'geo_attempts_user_created');
            $table->index(['ip_hash', 'created_at'], 'geo_attempts_ip_created');
            $table->index(['device_fingerprint', 'created_at'], 'geo_attempts_device_created');
            $table->index(['successful', 'created_at'], 'geo_attempts_success_created');
            $table->index(['risk_level', 'created_at'], 'geo_attempts_risk_created');
            $table->index('identifier_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('geolocation_login_attempts');
    }
};
