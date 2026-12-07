<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('resume_path')->nullable();
            $table->string('resume_original_name')->nullable();
            $table->string('resume_mime', 120)->nullable();
            $table->unsignedBigInteger('resume_size_bytes')->nullable();
            $table->timestamp('resume_uploaded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'resume_path',
                'resume_original_name',
                'resume_mime',
                'resume_size_bytes',
                'resume_uploaded_at',
            ]);
        });
    }
};
