<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->boolean('demo')->default(false);
            $t->timestamp('synced_at')->nullable();
            $t->boolean('failed')->default(false);
        });
        Schema::create('pulls', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->unique(['project_id', 'number']);
            $t->text('title');
            $t->string('author');
            $t->boolean('waiting');
            $t->timestamp('opened');
            $t->timestamp('reviewed')->nullable();
            $t->timestamp('merged')->nullable();
        });
        Schema::create('runs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('run');
            $t->unsignedInteger('attempt');
            $t->unique(['project_id', 'run', 'attempt']);
            $t->string('workflow');
            $t->string('result');
            $t->timestamp('finished');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('runs');
        Schema::dropIfExists('pulls');
        Schema::dropIfExists('projects');
    }
};
