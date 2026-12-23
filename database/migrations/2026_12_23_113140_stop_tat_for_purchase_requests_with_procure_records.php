<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * These PRs were fully procured before TAT existed, so their real waiting time is unknown.
     */
    public function up(): void
    {
        DB::table('status_periods')
            ->where('subject_type', 'App\Models\PurchaseRequests')
            ->where('status', 'md_dmd_approved')
            ->whereNull('ended_at')
            ->whereIn('subject_id', DB::table('purchase_request_details')->select('pr_id'))
            ->whereNotExists(fn ($line) => $line->from('purchase_request_details')
                ->join('items', 'items.id', '=', 'purchase_request_details.item_id')
                ->whereColumn('purchase_request_details.pr_id', 'status_periods.subject_id')
                ->whereNotExists(fn ($procured) => $procured->from('purchase_order_details')
                    ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_details.po_id')
                    ->whereColumn('purchase_orders.pr_id', 'purchase_request_details.pr_id')
                    ->whereColumn('purchase_order_details.itemcode', 'items.item_code')))
            ->delete();
    }

    public function down(): void
    {
        // The removed rows held only the rollout date, so there is nothing to restore.
    }
};
