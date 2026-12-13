<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'date',
        'clock_in',
        'clock_out',
        'comment',
    ];

    /**
     * 休憩の合計時間（total_break_time）
     *
     * @return Attribute<string, never> 01:00 の形。休憩が無ければ 00:00
     */
    protected function totalBreakTime(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->formatSeconds($this->breakSeconds()),
        );
    }

    /**
     * 休憩の合計を秒で返す。終わっていない休憩は数えない
     */
    private function breakSeconds(): int
    {
        $seconds = 0;

        foreach ($this->breaks as $break) {
            if ($break->break_out === null) {
                continue;
            }
            $seconds += Carbon::parse($break->break_in)->diffInSeconds(Carbon::parse($break->break_out));
        }

        return $seconds;
    }

    /**
     * 秒を、時:分の文字に直す
     *
     * @param  int  $seconds  直す秒数
     * @return string 08:00 の形。1分に満たない秒は切り捨てる
     */
    private function formatSeconds(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * 1日の労働時間（total_time）
     *
     * @return Attribute<string|null, never> 08:00 の形。退勤前は null
     */
    protected function totalTime(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->clock_out === null ? null : $this->formatSeconds($this->workSeconds()),
        );
    }

    /**
     * 1日の労働時間を秒で返す。出勤から退勤までの時間から休憩を引く
     *
     * @return int|null 退勤前は null
     */
    public function workSeconds(): ?int
    {
        if ($this->clock_out === null) {
            return null;
        }

        return Carbon::parse($this->clock_in)->diffInSeconds(Carbon::parse($this->clock_out)) - $this->breakSeconds();
    }

    // この勤怠が属するユーザー（多対1）
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // この勤怠が持つ休憩の一覧（1対多）
    public function breaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class);
    }

    // この勤怠が持つ修正申請の一覧（1対多）
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
