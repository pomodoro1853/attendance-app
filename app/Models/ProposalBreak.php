<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProposalBreak extends Model
{
    use HasFactory;

    protected $fillable = [
        'break_in',
        'break_out',
    ];

    // この申請した休憩が属する修正申請（多対1）
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
