<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Calendar module: events / seminars / trainings, the IAs they are for, and file attachments.
 * Also adds the two permissions (calendar.view, calendar.manage) and gives them to Super Admin and Regional Staff.
 * Other roles get them from the Roles page.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'calendar.view' => 'View the training and events calendar',
        'calendar.manage' => 'Create, edit, reschedule and delete calendar events',
    ];

    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('office_id')->index();
            $table->string('type', 20)->default('event');          // event | seminar | training
            $table->string('status', 20)->default('scheduled');    // scheduled | ongoing | completed | postponed | cancelled
            $table->string('title', 160);
            $table->text('description')->nullable();
            $table->string('venue', 200)->nullable();
            $table->string('resource_person', 160)->nullable();    // speaker / facilitator
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->boolean('all_day')->default(false);
            $table->unsignedInteger('expected_participants')->nullable();
            $table->unsignedInteger('actual_participants')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['office_id', 'starts_at']);
            $table->index('starts_at');
        });

        // Which IAs an event is meant for (optional).
        Schema::create('calendar_event_ias', function (Blueprint $table) {
            $table->unsignedBigInteger('calendar_event_id');
            $table->unsignedBigInteger('ia_profile_id');
            $table->primary(['calendar_event_id', 'ia_profile_id']);
            $table->index('ia_profile_id');
        });

        Schema::create('calendar_event_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('calendar_event_id')->index();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->timestamps();
        });

        foreach (self::PERMISSIONS as $code => $description) {
            DB::table('permissions')->updateOrInsert(['code' => $code], ['description' => $description]);
        }

        $permissionIds = DB::table('permissions')->whereIn('code', array_keys(self::PERMISSIONS))->pluck('id');
        $roleIds = DB::table('roles')->whereIn('code', ['super_admin', 'regional_staff'])->pluck('id');

        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                $row = ['role_id' => $roleId, 'permission_id' => $permissionId];

                if (! DB::table('role_permissions')->where($row)->exists()) {
                    DB::table('role_permissions')->insert($row);
                }
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->whereIn('code', array_keys(self::PERMISSIONS))->pluck('id');

        DB::table('role_permissions')->whereIn('permission_id', $ids)->delete();
        DB::table('permissions')->whereIn('id', $ids)->delete();

        Schema::dropIfExists('calendar_event_attachments');
        Schema::dropIfExists('calendar_event_ias');
        Schema::dropIfExists('calendar_events');
    }
};
