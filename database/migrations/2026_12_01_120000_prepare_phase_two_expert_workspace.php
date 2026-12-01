<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $seniorAccounts = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'super_admin')
            ->where('model_has_roles.model_type', 'App\\Models\\User')
            ->pluck('model_has_roles.model_id');

        $activeSeniors = DB::table('users')->whereIn('id', $seniorAccounts)->whereNull('deleted_at')
            ->where('status', 'active')->whereNotNull('password');
        $seniorId = (clone $activeSeniors)->where('mobile', config('auth.senior_expert_mobile'))->value('id');
        if ($seniorId === null && $activeSeniors->count() === 1) {
            $seniorId = $activeSeniors->value('id');
        }
        if ($seniorId === null && DB::table('users')->whereNull('deleted_at')->exists()) {
            throw new LogicException('Phase 2 requires one active senior expert. Configure SUPER_ADMIN_MOBILE to identify the account.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->json('workspace_permissions')->nullable();
            $table->string('invitation_hash', 64)->nullable()->unique();
            $table->timestamp('invitation_expires_at')->nullable();
        });

        Schema::table('greenhouses', function (Blueprint $table): void {
            $table->unsignedBigInteger('customer_id')->nullable()->change();
        });

        Schema::create('greenhouse_user', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('greenhouse_id')->constrained()->cascadeOnDelete();
            $table->primary(['user_id', 'greenhouse_id']);
            $table->index('greenhouse_id');
        });

        $retainedAccounts = $seniorId === null ? [] : [$seniorId];
        DB::table('users')->whereNotIn('id', $retainedAccounts)
            ->update(['status' => 'inactive', 'remember_token' => null]);
        DB::table('sessions')->whereNotNull('user_id')->whereNotIn('user_id', $retainedAccounts)->delete();
        DB::table('model_has_roles')->where('model_type', 'App\\Models\\User')
            ->whereIn('role_id', DB::table('roles')->where('name', 'super_admin')->select('id'))
            ->whereNotIn('model_id', $retainedAccounts)->delete();
        DB::table('roles')->whereIn('name', ['admin', 'greenhouse_owner'])->delete();
    }

    public function down(): void
    {
        // A Phase 2 record can be created before its customer is identified.
        if (DB::table('greenhouses')->whereNull('customer_id')->exists()) {
            throw new LogicException('Link a customer to each greenhouse before restoring the legacy schema.');
        }

        Schema::dropIfExists('greenhouse_user');
        Schema::table('greenhouses', fn (Blueprint $table) => $table->unsignedBigInteger('customer_id')->nullable(false)->change());
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['invitation_hash']);
            $table->dropColumn(['workspace_permissions', 'invitation_hash', 'invitation_expires_at']);
        });
    }
};
