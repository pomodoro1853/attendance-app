<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

// 申請一覧（US009。一般ユーザーは自分の申請だけを見る）
class ApplicationController extends Controller
{
    // 申請一覧を表示する（FN031・FN032）。承認待ちと承認済みのタブ分けは、ビューが approval_status の文字で行う
    public function index(Request $request): View
    {
        $user = $request->user();
        // 自分の申請だけを、申請した順（古い順）に取る
        $applications = $user->applications()->orderBy('id')->get();

        $formattedApplications = [];
        foreach ($applications as $application) {
            $formattedApplications[] = [
                'id' => $application->id,
                'approval_status' => $application->approval_status,
                'date' => $application->new_date->format('Y/m/d'),
                'comment' => $application->comment,
                'application_date' => $application->application_date,
            ];
        }

        return view('user.user-application-list', [
            'user' => $user,
            'formattedApplications' => $formattedApplications,
        ]);
    }
}
