<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tat_limits', function (Blueprint $table) {
            $table->id();
            $table->string('form');
            $table->string('status');
            $table->unsignedSmallInteger('days');
            $table->timestamps();

            $table->unique(['form', 'status']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('status_periods', function (Blueprint $table) {
            $table->id();
            $table->morphs('subject');
            $table->string('status');
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->unsignedSmallInteger('limit_days')->nullable();
            $table->unsignedInteger('days_taken')->nullable();
        });

        // Records already waiting start counting from rollout, so old ones are not all overdue at once.
        $waiting = [
            'purchase_requests' => ['App\Models\PurchaseRequests', ['submitted', 'hod_approved', 'approved', 'md_dmd_approved']],
            'purchase_orders' => ['App\Models\PurchaseOrders', ['submitted', 'reimbursement_pending']],
            'petty_cash_reimbursments' => ['App\Models\PettyCashReimbursment', ['submited', 'dep_approved']],
            'advance_forms' => ['App\Models\AdvanceForm', ['submitted', 'hod_approved']],
        ];

        foreach ($waiting as $table => [$model, $statuses]) {
            DB::table('status_periods')->insertUsing(
                ['subject_type', 'subject_id', 'status', 'started_at'],
                DB::table($table)
                    ->selectRaw('?, id, status, ?', [$model, now()->toDateTimeString()])
                    ->whereIn('status', $statuses),
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('status_periods');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('tat_limits');
    }
};
