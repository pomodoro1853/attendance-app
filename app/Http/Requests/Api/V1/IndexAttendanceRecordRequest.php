<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

// 公開API の勤怠一覧の絞り込み・ページの入力チェック（AP01・FN058・FN065）。どれも送らなくてよい
class IndexAttendanceRecordRequest extends FormRequest
{
    // 一覧はログインしなくても使える（AP01 の認証は不要）
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
            'page' => ['nullable', 'integer', 'min:1'],
            // 1ページの件数は最大 100（AP01）
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * エラーの文（FN065）。仕様書に文言が無いので、項目と正しい形が分かる文にする
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.integer' => 'ユーザーIDは数字で指定してください。',
            'date.date_format' => '日付はYYYY-MM-DDの形式で指定してください。',
            'month.date_format' => '年月はYYYY-MMの形式で指定してください。',
            'page.integer' => 'ページ番号は1以上の数字で指定してください。',
            'page.min' => 'ページ番号は1以上の数字で指定してください。',
            'per_page.integer' => '1ページの件数は1〜100の数字で指定してください。',
            'per_page.min' => '1ページの件数は1〜100の数字で指定してください。',
            'per_page.max' => '1ページの件数は1〜100の数字で指定してください。',
        ];
    }
}
