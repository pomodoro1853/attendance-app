# アプリケーション名

coachtech 勤怠管理アプリ

## 概要

ある企業が開発した独自の勤怠管理アプリ、ユーザーの勤怠と管理を目的とし、機能や画面が複雑で使いづらさを抑えたアプリケーションの実装

## ER図

![ER図](勤怠アプリのER図.jpg)

## 環境構築手順

### 1. リポジトリを clone して動かす

- アプリを取得して、フォルダに入る

```
git clone https://github.com/pomodoro1853/attendance-app.git
```

```
cd attendance-app
```

- PHP のパッケージを入れる

```
docker run --rm \
  -u "$(id -u):$(id -g)" \
  -v "$(pwd):/var/www/html" \
  -w /var/www/html \
  laravelsail/php82-composer:latest \
  composer install
```

- 設定ファイルを作る（DB・メールの値は設定済み）

```
cp .env.example .env
```

- 起動し、MySQL の準備が終わるまで待つ

```
./vendor/bin/sail up -d --wait
```

- 暗号の鍵を作り、テーブルとダミーデータを作る

```
./vendor/bin/sail artisan key:generate
```

```
./vendor/bin/sail artisan migrate --seed
```

- 画面の CSS を作る

```
./vendor/bin/sail npm install
```

```
./vendor/bin/sail npm run build
```

※ Apple Silicon（M1/M2/M3/M4 等）の場合は、`sail up` の前に、compose.yaml の mysql に `platform: 'linux/amd64'` を追記してください。

### 2.（参考）プロジェクトを新規作成したときの手順

※clone して動かす場合、下記の手順は不要です。

1. Laravel 10 プロジェクトを新規作成
   （最新版を避けるためバージョンを明示）

以下のDockerコマンドを実行して、Laravel 10.xを明示的に指定してプロジェクトを作成します。

```
docker run --rm \
 -u "$(id -u):$(id -g)" \
 -v "$(pwd):/var/www/html" -w /var/www/html \
 -e COMPOSER_CACHE_DIR=/tmp/composer_cache \
 laravelsail/php82-composer:latest \
 composer create-project laravel/laravel:^10.0 attendance-app
cd attendance-app
```

2. Laravel Sail を導入（mysql, mailpit）

```
docker run --rm -u "$(id -u):$(id -g)" -v "$(pwd):/var/www/html" -w /var/www/html \
 laravelsail/php82-composer:latest \
 php artisan sail:install --with=mysql,mailpit
```

※ Apple Silicon(M1/M2/M3/M4等)の場合は compose.yaml の mysql に「platform: 'linux/amd64'」を追記。

3. phpMyAdmin を compose.yaml に追記
   （mysql の下に追加）

compose.yaml を開き、mysql サービスの後に以下の設定を追加してください。

```
phpmyadmin:
  image: 'phpmyadmin:latest'
  ports:
    - '${FORWARD_PHPMYADMIN_PORT:-8080}:80'
  environment:
    PMA_HOST: mysql
    PMA_USER: '${DB_USERNAME}'
    PMA_PASSWORD: '${DB_PASSWORD}'
  networks:
    - sail
  depends_on:
    - mysql
```

4. .env を編集（DB / メール）

.env ファイルを開き、データベース接続情報が以下と一致していることを確認します。

```
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=sail
DB_PASSWORD=password
```

```
MAIL_MAILER=smtp
MAIL_HOST=mailpit
MAIL_PORT=1025
```

5. 提供Bladeの移入（以下の「提供Bladeについて」を参照）

`git clone -b basic https://github.com/coachtech-prepared-file/Preparedblade-mockcase-Attendance.git`

→ クローンした resources/ を、自分のプロジェクトの resources/ に上書きコピー

（応用機能の着手時に advanced ブランチの resources/ を再移入）

    ↓
    ↓ 詳細
    ↓

ブランチ構成
| **ブランチ** | **用途** | **移入タイミング** |
| --- | --- | --- |
| `basic` | 基本機能用テンプレート | 基本機能の実装開始時 |
| `advanced` | 応用機能用テンプレート | 基本機能完了後、応用機能の着手時 |

basic → advanced での主な変更点
追加: resources/views/reports/index.blade.php（マイ勤怠レポート画面）
追加: resources/css/reports/index.css（マイ勤怠レポート画面のスタイル）

使い方
Step 1: 基本機能の実装開始時（basic ブランチ）

1. リポジトリをクローン
   ターミナルで、自分のLaravelプロジェクトとは 別の場所 に以下を実行します。

```
git clone -b basic https://github.com/coachtech-prepared-file/Preparedblade-mockcase-Attendance.git
```

2. Finder（またはエクスプローラー）でフォルダを開く

```
open Preparedblade-mockcase-Attendance   # macOS の場合
```

※Windows の場合はエクスプローラーでクローン先のフォルダを開いてください。

3. resources/ と public/images/ を自分のプロジェクトに移入
   クローンしたフォルダ内の resources/ を、自分のLaravelプロジェクトの resources/ に 上書き でコピー（またはドラッグ＆ドロップ）してください。

続けて、クローンしたフォルダ内の public/images/ を、自分のLaravelプロジェクトの public/ に 上書き でコピーしてください。ヘッダーのロゴ（logo.svg）と、勤怠一覧画面で使用するアイコン（arrow.png / calender.png）が含まれます。※ このリポジトリでは calender.png を calendar.png に名前を変えています。

4. クローンしたフォルダの削除
   移入が完了したら、クローンした Preparedblade-mockcase-Attendance フォルダは不要です。 Finder（またはエクスプローラー）上でゴミ箱に移動してください。

Step 2: 応用機能の着手時（advanced ブランチ）
基本機能の実装が完了し応用機能に着手する際に、advanced ブランチ から resources/ を再取得します。 手順は Step 1 と同様ですが、クローン時のブランチを advanced に変更してください。

補足
本テンプレートの CSS は手書きCSS（Tailwind は使用していません）で、resources/css/ 配下に配置され Vite でビルドされます。

6. フロントエンド（Vite）

```
// vite.config.js を以下の内容に置き換える（提供CSSを個別に入力指定する）

import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
plugins: [
laravel({
input: [
'resources/js/app.js',
'resources/css/sanitize.css',
'resources/css/common.css',
'resources/css/auth/verify-email.css',
'resources/css/user/register.css',
'resources/css/user/user-login.css',
'resources/css/user/attendance-register.css',
'resources/css/user/user-attendance-list.css',
'resources/css/user/user-detail.css',
'resources/css/user/user-application-list.css',
'resources/css/admin/admin-login.css',
'resources/css/admin/admin-attendance-list.css',
'resources/css/admin/admin-detail.css',
'resources/css/admin/admin-application-list.css',
'resources/css/admin/admin-application-detail.css',
'resources/css/admin/staff-list.css',
'resources/css/admin/staff-attendance-list.css',
'resources/css/reports/index.css', // ※ 応用（マイ勤怠レポート）用。基本のみの場合はこの行を除いてよい。
],
refresh: true,
}),
],
});
```

7. アプリ起動 & 初期化

```
./vendor/bin/sail up -d
```

```
./vendor/bin/sail artisan key:generate
```

```
./vendor/bin/sail artisan migrate --seed
```

```
./vendor/bin/sail npm install
```

```
./vendor/bin/sail npm run dev
```

```
（エイリアス推奨: alias sail='[ -f sail ] && bash sail || bash vendor/bin/sail'）
```

■ 指定技術スタック外のパッケージは追加しないこと（laravel-lang/\* 等）。
日本語化は lang/ へメッセージファイルを手動配置して対応する（サプライチェーン攻撃対策）

8. アクセス

- アプリ: `http://localhost`
- phpMyAdmin: `http://localhost:8080`
- Mailpit: `http://localhost:8025`

## ログイン情報

| 名前      | 権限         | メールアドレス      | パスワード | ログイン画面                   |
| --------- | ------------ | ------------------- | ---------- | ------------------------------ |
| ユーザー1 | 一般ユーザー | `user1@example.com` | `password` | `http://localhost/login`       |
| ユーザー2 | 一般ユーザー | `user2@example.com` | `password` | `http://localhost/login`       |
| ユーザー3 | 管理者       | `user3@example.com` | `password` | `http://localhost/admin/login` |

※ 3人ともメール認証済みです。管理者は打刻をしないため、管理者の勤怠のダミーデータはありません。

## テスト

```bash
./vendor/bin/sail artisan test
```

## 公開APIの試し方

一覧（GET）と詳細（GET）はログインなしで使えます。登録・更新・削除にはトークン（Bearer）が要ります。

- トークンを作る（user1 の分。表示された文字列を控える）

```
./vendor/bin/sail artisan tinker --execute="echo App\Models\User::find(1)->createToken('test')->plainTextToken;"
```

- 一覧を取る

```
curl -H "Accept: application/json" http://localhost/api/v1/attendance-records
```

- 勤怠を登録する（`<トークン>` を控えた文字列に置き換える）

```
curl -X POST http://localhost/api/v1/attendance-records \
 -H "Accept: application/json" -H "Content-Type: application/json" \
 -H "Authorization: Bearer <トークン>" \
 -d '{"date":"2030-01-01","clock_in":"09:00:00","clock_out":"18:00:00"}'
```

## 使用技術

- 開発言語：PHP 8.2
- フレームワーク：Laravel 10.x
- データベース：MySQL 8.4
- 開発環境：Docker / Laravel Sail
- バージョン管理：Git / GitHub
- フロントエンド：Vite

## URL

- 環境開発： `http://localhost`
- phpMyAdmin： `http://localhost:8080`
- 一般ユーザー登録画面： `http://localhost/register`
- 一般ユーザーログイン画面： `http://localhost/login`
- 管理者ログイン画面： `http://localhost/admin/login`
- Mailpit（認証メールの確認）： `http://localhost:8025`

## 作成者

村上　智大
