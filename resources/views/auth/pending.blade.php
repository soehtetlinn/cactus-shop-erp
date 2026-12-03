<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }} – Waiting for approval</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f4f7f5; display: grid; place-items: center; min-height: 100vh; margin: 0; color: #1f2937; }
        .card { background: #fff; padding: 2rem 2.5rem; border-radius: 1rem; box-shadow: 0 4px 20px rgba(0,0,0,.06); max-width: 28rem; text-align: center; }
        h1 { font-size: 1.25rem; margin: 0 0 .75rem; color: #047857; }
        p { margin: .5rem 0; line-height: 1.5; }
        a { color: #047857; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Waiting for approval</h1>
        <p>Your account was created. The shop Admin has to approve it before you can sign in.</p>
        <p>บัญชีของคุณถูกสร้างแล้ว กรุณารอผู้ดูแลระบบอนุมัติก่อนเข้าใช้งาน</p>
        <p><a href="{{ filament()->getPanel('admin')->getLoginUrl() }}">Back to sign in</a></p>
    </div>
</body>
</html>
