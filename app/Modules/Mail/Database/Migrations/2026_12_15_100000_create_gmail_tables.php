<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gmail for the team (user request, 15 Dec 2026; docs/GMAIL_PLAN.md). Each
 * person connects their own Workspace Gmail (mail_accounts, the key Google
 * gives kept encrypted); the emails they send a lead or a client from here
 * are kept on that lead or client (email_threads, email_messages), nothing
 * else of their mailbox.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('provider', 20)->default('google');
            $table->string('address', 190)->unique();
            $table->string('google_sub', 64)->nullable();
            $table->text('refresh_token');
            $table->text('access_token')->nullable();
            $table->timestamp('access_expires_at')->nullable();
            $table->string('scopes', 1000)->nullable();
            // active | reconnect (Google stopped accepting the key: the person connects again)
            $table->string('status', 20)->default('active');
            $table->string('last_error', 300)->nullable();
            // Phase 2: where reading new mail goes on from, and when Gmail's watch runs out.
            $table->string('history_id', 40)->nullable();
            $table->timestamp('watch_expires_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });

        Schema::create('email_threads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            // Whose mailbox the thread is in. Kept when they disconnect: the emails stay part of the lead.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mailbox', 190);
            $table->string('gmail_thread_id', 40);
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('subject', 255)->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['mailbox', 'gmail_thread_id']);
            $table->index(['brand_id', 'lead_id']);
            $table->index(['brand_id', 'client_id']);
        });

        Schema::create('email_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_thread_id')->constrained()->cascadeOnDelete();
            $table->string('gmail_message_id', 40);
            // The message's own Message-ID header, for replies that stay in the same conversation.
            $table->string('message_id_header', 255)->nullable();
            $table->string('direction', 3);
            $table->string('from_address', 190);
            $table->json('to')->nullable();
            $table->json('cc')->nullable();
            $table->string('subject', 255)->nullable();
            $table->longText('body_text')->nullable();
            $table->longText('body_html')->nullable();
            $table->json('attachments')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['email_thread_id', 'gmail_message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('email_threads');
        Schema::dropIfExists('mail_accounts');
    }
};
