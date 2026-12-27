<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class EmployeeLoan extends Model
{
    use BelongsToCompany;

    protected $guarded = [];

    protected $casts = [
        'amount' => 'decimal:2',
        'balance' => 'decimal:2',
        'granted_date' => 'date',
        'active' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(ThirdParty::class, 'third_party_id');
    }
}
