<?php

namespace App\Http\Requests;

use Laravel\Fortify\Http\Requests\LoginRequest as FortifyLoginRequest;

/**
 * ログインの入力チェック（US002・US004 で共用。FN008・FN009・FN015・FN016）。email の形式ルールは付けない
 */
class LoginRequest extends FortifyLoginRequest
{
    /**
     * 入力欄ごとの決まり
     */
    public function rules(): array
    {
        return [
            'email' => 'required',
            'password' => 'required',
        ];
    }

    /**
     * エラーの文（FN009 の a・b）
     */
    public function messages(): array
    {
        return [
            'email.required' => 'メールアドレスを入力してください',
            'password.required' => 'パスワードを入力してください',
        ];
    }
}
