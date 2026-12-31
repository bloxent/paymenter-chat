<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The words first: a shop with other columns stops here, before a table is made.
        NotificationTemplate::firstOrNew(['key' => 'bxchat_answer'])->forceFill(['subject' => '{{ $name }} answered you in the chat', 'body' => "# There is an answer for you\n\n**{{ \$name }}** wrote:\n\n{{ \$text }}\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ \$url }}\">\nGo on talking\n</a>\n</div>", 'enabled' => true, 'mail_enabled' => 'choice_on', 'in_app_enabled' => 'choice_on', 'in_app_title' => '{{ $name }} answered you in the chat', 'in_app_body' => '{{ $text }}', 'in_app_url' => '{{ $url }}', 'edit_preference_message' => 'Tell me when somebody answers in the chat after I left'])->save();
        Schema::create('ext_bloxent_chat_talks', function (Blueprint $table): void {
            $table->id();
            // Opens the talk for somebody without an account. It lies only in their browser.
            $table->string('key', 40)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->string('name', 80)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('language', 12)->default('en');
            // asks (the pages answer), waits (for a person), open (somebody took it), left (a message, nobody was here), closed
            $table->string('state', 8)->default('asks')->index();
            $table->foreignId('staff_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained('tickets')->nullOnDelete();
            $table->string('page', 300)->nullable();
            $table->string('cart', 40)->nullable();
            $table->unsignedBigInteger('last')->default(0);
            $table->unsignedBigInteger('seen')->default(0);
            $table->unsignedBigInteger('read')->default(0);
            $table->boolean('told')->default(false);
            $table->boolean('is_blocked')->default(false);
            $table->boolean('helped')->nullable();
            $table->string('word', 500)->nullable();
            $table->timestamp('here_at')->nullable();
            $table->timestamp('waits_at')->nullable();
            $table->timestamp('first_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'updated_at']);
        });
        Schema::create('ext_bloxent_chat_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('talk_id')->constrained('ext_bloxent_chat_talks')->cascadeOnDelete();
            // guest (who asks), team, pages (the answer from the pages), word (what happened), note (only the team reads it)
            $table->string('who', 6);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('text')->nullable();
            $table->json('more')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['talk_id', 'id']);
        });
        Schema::create('ext_bloxent_chat_phrases', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->text('text');
            $table->timestamps();
        });
        Schema::create('ext_bloxent_chat_hellos', function (Blueprint $table): void {
            $table->id();
            $table->string('path', 200)->default('*');
            $table->string('text', 300);
            $table->unsignedSmallInteger('seconds')->default(20);
            $table->string('language', 12)->nullable();
            $table->boolean('only_here')->default(true);
            $table->boolean('is_on')->default(true);
            $table->timestamps();
        });
        Schema::create('ext_bloxent_chat_people', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('is_on')->default(false);
            $table->timestamp('seen_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['people', 'hellos', 'phrases', 'lines', 'talks'] as $one) {
            Schema::dropIfExists("ext_bloxent_chat_$one");
        }
        NotificationTemplate::where('key', 'bxchat_answer')->delete();
    }
};
