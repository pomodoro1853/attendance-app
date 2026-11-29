<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// 勤怠詳細の「修正」の入力チェック（FN028・FN029。管理者の直接修正 FN039 と共用）
class AttendanceCorrectionRequest extends FormRequest
{
    // 誰の勤怠かはコントローラーで確かめる（他人なら 403）ので、ここでは止めない
    public function authorize(): bool
    {
        return true;
    }

    // 決まりは基本設計書のバリデーション表のとおり
    public function rules(): array
    {
        // 退勤前（退勤が空欄）でも申請できる。before_or_equal などの比べる決まりは、date_format と一緒なら相手が空のとき通すので、そのまま書ける
        $hasClockOut = $this->filled('new_clock_out');

        return [
            'new_clock_in' => ['required', 'date_format:H:i', 'before_or_equal:new_clock_out'],
            'new_clock_out' => ['nullable', 'date_format:H:i'],
            'new_break_in.*' => [
                'nullable',
                'date_format:H:i',
                'required_with:new_break_out.*',
                'after_or_equal:new_clock_in',
                'before_or_equal:new_clock_out',
            ],
            // 休憩の終わりは、退勤が入っているときだけ必須（休憩中のまま申請できるように）
            'new_break_out.*' => [
                'nullable',
                'date_format:H:i',
                'after_or_equal:new_break_in.*',
                'before_or_equal:new_clock_out',
                Rule::when($hasClockOut, ['required_with:new_break_in.*']),
            ],
            'comment' => ['required', 'max:255'],
        ];
    }

    // エラーの文（FN029）。仕様書に文言が無いもの（形式違い・休憩の前後の逆転・文字数）は、近い場面の文言に合わせる
    public function messages(): array
    {
        $clockMessage = '出勤時間もしくは退勤時間が不適切な値です';
        $breakMessage = '休憩時間が不適切な値です';

        return [
            'new_clock_in.required' => $clockMessage,
            'new_clock_in.date_format' => $clockMessage,
            // 出勤が退勤より後のときは、一般ユーザーと管理者で文言が違う（テストケース ID11 と ID13）
            'new_clock_in.before_or_equal' => $this->user()->admin_status ? $clockMessage : '出勤時間が不適切な値です',
            'new_clock_out.date_format' => $clockMessage,
            'new_break_in.*.date_format' => $breakMessage,
            'new_break_in.*.required_with' => $breakMessage,
            'new_break_in.*.after_or_equal' => $breakMessage,
            'new_break_in.*.before_or_equal' => $breakMessage,
            'new_break_out.*.date_format' => $breakMessage,
            'new_break_out.*.required_with' => $breakMessage,
            'new_break_out.*.after_or_equal' => $breakMessage,
            'new_break_out.*.before_or_equal' => '休憩時間もしくは退勤時間が不適切な値です',
            'comment.required' => '備考を記入してください',
            'comment.max' => '備考は255文字以内で入力してください',
        ];
    }

    // rules() では書けない「休憩どうしの重なり」を、ほかの決まりを通ったあとに確かめる
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // ほかの決まりで既にエラーなら、時刻の形が正しいとは限らないので比べない
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // 開始と終了がそろった休憩だけを、開始の早い順に並べる。index は画面の何番目の欄か（エラーを出す場所）
            $breaks = collect($this->input('new_break_in', []))
                ->map(fn ($in, $index) => ['index' => $index, 'in' => $in, 'out' => $this->input("new_break_out.$index")])
                ->filter(fn ($break) => $break['in'] !== null && $break['out'] !== null)
                ->sortBy('in')
                ->values();

            // 隣り合う2つを比べ、後の休憩が、前の休憩の終わりより前に始まっていたら重なり。同じ時刻はよい
            for ($i = 1; $i < $breaks->count(); $i++) {
                if ($breaks[$i]['in'] < $breaks[$i - 1]['out']) {
                    $validator->errors()->add('new_break_in.'.$breaks[$i]['index'], '休憩時間が不適切な値です');
                }
            }
        });
    }
}
