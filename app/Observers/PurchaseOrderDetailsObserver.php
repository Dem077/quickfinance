<?php

namespace App\Observers;

use App\Models\PurchaseOrderDetails;

class PurchaseOrderDetailsObserver
{
    public function saved(PurchaseOrderDetails $purchaseOrderDetails): void
    {
        $purchaseOrderDetails->purchaseOrder?->purchaseRequest?->syncProcurementTat();
    }

    public function deleted(PurchaseOrderDetails $purchaseOrderDetails): void
    {
        $purchaseOrderDetails->purchaseOrder?->purchaseRequest?->syncProcurementTat();
    }
}
