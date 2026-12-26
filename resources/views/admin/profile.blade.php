@extends('layouts.admin')
@section('title', 'My profile')

@section('content')
<div class="max-w-2xl space-y-5">
    <h1 class="text-xl font-bold text-gray-900">My profile</h1>
    <div class="bg-white rounded-2xl shadow-sm p-6">
        @include('partials.avatar-uploader', ['user' => $user, 'url' => route('account.photo')])
        <dl class="mt-6 pt-5 border-t border-gray-100 grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            @foreach(['Name' => $user->name, 'Email' => $user->email, 'Phone' => $user->phone ?: 'Not added', 'Role' => \App\Models\User::roleLabel($user->role)] as $label => $value)
                <div class="min-w-0"><dt class="text-gray-500">{{ $label }}</dt><dd class="mt-0.5 font-medium text-gray-900 break-words">{{ $value }}</dd></div>
            @endforeach
        </dl>
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('account.profile') }}" class="bg-orange-600 hover:bg-orange-700 text-white px-5 py-2.5 rounded-lg text-sm font-semibold">Edit details or password</a>
            <a href="{{ route('admin.two-factor.show') }}" class="border border-gray-200 text-gray-700 hover:bg-gray-50 px-5 py-2.5 rounded-lg text-sm font-semibold">Two-factor sign-in</a>
        </div>
    </div>
</div>
@endsection
