<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ema_settings')) Schema::create('ema_settings', function (Blueprint $t) {
            $t->unsignedBigInteger('school_id')->primary();
            $t->longText('configuration');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        if (!Schema::hasTable('ema_requests')) Schema::create('ema_requests', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('applicant_id');
            $t->string('school_year', 9);
            $t->string('title', 180);
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->string('status', 20)->default('draft');
            $t->unsignedInteger('revision')->default(0);
            $t->unsignedSmallInteger('current_step')->nullable();
            $t->longText('details');
            $t->longText('workflow')->nullable();
            $t->text('planning_note')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('planned_at')->nullable();
            $t->timestamps();
            $t->index(['school_id','status','starts_at'],'ema_status_date');
            $t->index(['school_id','applicant_id','status'],'ema_applicant');
        });
        if (!Schema::hasTable('ema_reviewers')) Schema::create('ema_reviewers', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('request_id');
            $t->unsignedInteger('revision');
            $t->unsignedSmallInteger('step');
            $t->unsignedBigInteger('user_id');
            $t->string('name', 255);
            $t->string('status', 16)->default('pending');
            $t->text('note')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->unique(['request_id','revision','step','user_id'],'ema_review_unique');
            $t->index(['user_id','status','request_id'],'ema_review_inbox');
        });
        if (!Schema::hasTable('ema_events')) Schema::create('ema_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('request_id');
            $t->unsignedInteger('revision');
            $t->unsignedBigInteger('actor_id');
            $t->string('actor_name',255);
            $t->string('event',32);
            $t->text('note')->nullable();
            $t->longText('snapshot')->nullable();
            $t->timestamp('created_at');
            $t->index(['request_id','id']);
        });
        if (!Schema::hasTable('ema_attachments')) Schema::create('ema_attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('request_id');
            $t->unsignedBigInteger('uploaded_by');
            $t->string('name',255);
            $t->string('path',255);
            $t->unsignedBigInteger('size');
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->index(['request_id','removed_at']);
        });
        if (!Schema::hasTable('ema_notifications')) Schema::create('ema_notifications', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('request_id');
            $t->unsignedInteger('revision');
            $t->string('event',32);
            $t->unsignedSmallInteger('step')->default(0);
            $t->unsignedBigInteger('user_id');
            $t->string('username',255);
            $t->string('subject',180);
            $t->text('body');
            $t->string('status',20)->default('pending');
            $t->timestamp('attempted_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamps();
            $t->unique(['request_id','revision','event','step','user_id'],'ema_notification_unique');
            $t->index(['school_id','status','id'],'ema_notification_queue');
            $t->index(['user_id','request_id'],'ema_notification_access');
        });
    }

    public function down(): void
    {
        foreach (['ema_notifications','ema_attachments','ema_events','ema_reviewers','ema_requests','ema_settings'] as $table) Schema::dropIfExists($table);
    }
};
