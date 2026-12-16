<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gmail phases 2 to 4 (user request, 16 Dec 2026; docs/GMAIL_PLAN.md): new email
 * from leads and clients is read from each person's Gmail (`mail:sync`), a thread
 * knows whether its owner has seen the latest email, and a brand keeps email
 * templates. Code reads all of it behind Gmail::syncReady() / templatesReady().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_accounts', function (Blueprint $table): void {
            $table->timestamp('synced_at')->nullable()->after('watch_expires_at');
        });

        Schema::table('email_threads', function (Blueprint $table): void {
            // A new email from them that the mailbox's owner has not opened yet.
            $table->boolean('unread')->default(false)->after('subject');
            $table->timestamp('last_inbound_at')->nullable()->after('last_message_at');
            $table->index(['user_id', 'unread']);
        });

        Schema::table('email_messages', function (Blueprint $table): void {
            // The first words, for lists (never sent anywhere).
            $table->string('snippet', 200)->nullable()->after('subject');
            $table->index('gmail_message_id');
        });

        Schema::create('email_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('subject', 200);
            $table->text('body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['brand_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');

        Schema::table('email_messages', function (Blueprint $table): void {
            $table->dropIndex(['gmail_message_id']);
            $table->dropColumn('snippet');
        });

        Schema::table('email_threads', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'unread']);
            $table->dropColumn(['unread', 'last_inbound_at']);
        });

        Schema::table('mail_accounts', function (Blueprint $table): void {
            $table->dropColumn('synced_at');
        });
    }
};
