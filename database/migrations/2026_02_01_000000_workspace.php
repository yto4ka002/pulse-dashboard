<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('people', function (Blueprint $t) {
            $t->id();
            $t->boolean('demo');
            $t->string('github');
            $t->unique(['demo', 'github']);
            $t->string('login');
            $t->string('role');
            $t->string('state');
        });
        Schema::create('cycles', function (Blueprint $t) {
            $t->id();
            $t->boolean('demo');
            $t->string('title');
            $t->date('starts');
            $t->date('ends');
        });
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->boolean('demo');
            $t->string('title');
            $t->text('details')->nullable();
            $t->string('owner')->nullable();
            $t->date('due')->nullable();
            $t->foreignId('cycle_id')->nullable()->constrained('cycles')->nullOnDelete();
            $t->string('stage');
            $t->string('priority');
            $t->timestamp('completed')->nullable();
            $t->timestamps();
        });
        Schema::create('agenda', function (Blueprint $t) {
            $t->id();
            $t->boolean('demo');
            $t->string('title');
            $t->string('kind');
            $t->date('day');
            $t->string('time');
        });
        Schema::create('journal', function (Blueprint $t) {
            $t->id();
            $t->boolean('demo');
            $t->string('actor');
            $t->text('message');
            $t->timestamp('created_at');
        });
        Schema::create('digests', function (Blueprint $t) {
            $t->id();
            $t->boolean('demo');
            $t->date('day');
            $t->unique(['demo', 'day']);
            $t->text('body');
        });
        Schema::create('receipts', function (Blueprint $t) {
            $t->id();
            $t->boolean('demo');
            $t->string('recipient');
            $t->string('fingerprint');
            $t->unique(['demo', 'recipient', 'fingerprint']);
        });
    }

    public function down(): void
    {
        foreach (['receipts', 'digests', 'journal', 'agenda', 'tickets', 'cycles', 'people'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
