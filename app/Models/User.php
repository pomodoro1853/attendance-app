<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

// MustVerifyEmail: 会員登録のあと、メールの確認が済むまで verified の付いた画面に入れない（ID16・FN011）
class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    // 作ったばかりの（まだ DB から読み直していない）モデルにも、DB と同じ初期値を持たせる。
    // これが無いと、新しく作った人の admin_status が null になり、権限の判定がずれる
    protected $attributes = [
        'admin_status' => false,
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'admin_status' => 'boolean',
    ];

    /**
     * 今日の勤怠の状態（attendance_status。FN019）
     *
     * @return Attribute<string, never> 勤務外・出勤中・休憩中・退勤済のどれか
     */
    protected function attendanceStatus(): Attribute
    {
        return Attribute::make(
            get: function () {
                $record = $this->attendanceRecords()->where('date', today()->toDateString())->first();
                if ($record === null) {
                    return '勤務外';
                }

                if ($record->clock_out !== null) {
                    return '退勤済';
                }

                if ($record->breaks()->whereNull('break_out')->exists()) {
                    return '休憩中';
                }

                return '出勤中';
            },
        );
    }

    // このユーザーが持つ勤怠の一覧（1対多）
    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    // このユーザーが持つ修正申請の一覧（1対多）
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
