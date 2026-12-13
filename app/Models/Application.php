<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Application extends Model
{
    use HasFactory;

    const STATUS_PENDING = 1;

    const STATUS_APPROVED = 2;

    protected $fillable = [
        'approval_status',
        'new_clock_in',
        'new_clock_out',
        'new_date',
        'comment',
    ];

    protected $casts = [
        'new_date' => 'date',
    ];

    /**
     * 承認の状態（approval_status）。DB の番号を画面に出す文字に直す
     *
     * @return Attribute<string, never> 承認待ち・承認済み・不明のどれか
     */
    protected function approvalStatus(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => [
                self::STATUS_PENDING => '承認待ち',
                self::STATUS_APPROVED => '承認済み',
            ][$value] ?? '不明',
        );
    }

    /**
     * 申請した日（application_date）
     *
     * @return Attribute<string, never> 2023/06/01 の形
     */
    protected function applicationDate(): Attribute
    {
        return Attribute::make(
            get: function () {
                return $this->created_at->format('Y/m/d');
            },
        );
    }

    // この修正申請が属するユーザー（多対1）
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // この修正申請が属する勤怠（多対1）
    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    // この修正申請が持つ申請した休憩の一覧（1対多）
    public function proposalBreaks(): HasMany
    {
        return $this->hasMany(ProposalBreak::class);
    }
}
