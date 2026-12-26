{{-- No access. Standalone (no layout): it must render even when the layout cannot. --}}
@php
    $admin = request()->is('admin', 'admin/*');
    $message = $exception->getMessage() ?: 'You do not have permission to open this page.';
    $home = url('/');
    try {
        if ($admin && auth()->user()?->canAccessAdmin()) {
            $home = \App\Support\Access\Access::can(auth()->user(), 'dashboard.view') ? route('admin.dashboard') : \App\Support\Access\Access::home(auth()->user());
        } else {
            $admin = false;
        }
    } catch (\Throwable) {
        $admin = false;
    }
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>No access</title>
    <style>
        :root { color-scheme: light dark; --bg: #f6f7f9; --card: #fff; --ink: #1f2937; --soft: #6b7280; --line: #e5e7eb; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0b1120; --card: #111827; --ink: #f3f4f6; --soft: #9ca3af; --line: #374151; } }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--bg); color: var(--ink); font: 16px/1.6 Inter, system-ui, sans-serif; }
        main { max-width: 27rem; margin: 1rem; padding: 2rem; background: var(--card); border: 1px solid var(--line); border-radius: 1rem; }
        h1 { font-size: 1.35rem; line-height: 1.3; margin: 0 0 .5rem; } p { margin: 0 0 1.5rem; color: var(--soft); }
        a { display: inline-block; padding: .6rem 1.1rem; border-radius: .75rem; background: #4f46e5; color: #fff; font-weight: 600; font-size: .9rem; text-decoration: none; }
    </style>
</head>
<body><main>
    <h1>You can’t open this page</h1>
    <p>{{ $message }}</p>
    <a href="{{ $home }}">{{ $admin ? 'Back to the admin panel' : 'Go to the home page' }}</a>
</main></body>
</html>
