<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('git_commits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->string('sha', 40);
            $t->string('author');
            $t->string('github_id')->nullable();
            $t->text('subject');
            $t->timestamp('committed_at')->index();
            $t->unique(['project_id', 'sha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('git_commits');
    }
};
