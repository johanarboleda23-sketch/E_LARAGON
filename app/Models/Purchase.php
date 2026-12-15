<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPayments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Purchase extends Model
{
    use BelongsToCompany;
    use HasPayments;
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = ['purchase_date' => 'date'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deleter()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function adjustmentNotes(): HasMany
    {
        return $this->hasMany(PurchaseAdjustment::class);
    }

    public function balanceDue(float $total): float
    {
        $adjustments = $this->relationLoaded('adjustmentNotes')
            ? $this->adjustmentNotes
            : $this->adjustmentNotes()->get();
        $debitAdjustments = (float) $adjustments->where('type', 'debito')->sum('total_value');
        $creditAdjustments = (float) $adjustments->where('type', 'credito')->sum('total_value');

        return max(0, round($total + $debitAdjustments - $creditAdjustments - $this->paidAmount(), 2));
    }
}
