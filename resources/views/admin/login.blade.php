@extends('admin.layout')
@section('title', 'Sign in')
@section('body-class', 'admin-login')
@section('standalone', 'yes')
@section('content')
<section class="login-card" aria-labelledby="login-title">
    <div class="login-brand">
        <strong>{{ config('app.name') }}</strong>
        <a href="/">Back to shop <span aria-hidden="true">↗</span></a>
    </div>
    <div class="login-content">
        <h1 id="login-title">Admin sign in</h1>
        @if ($errors->any())
        <div class="error" id="login-error" role="alert">{{ $errors->first() }}</div>
        @endif
        <form method="post" action="/admin/login" class="fields" @if ($errors->any()) aria-describedby="login-error" @endif>
            @csrf
            <label>Email
                <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" inputmode="email">
            </label>
            <label>Password
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            <button type="submit">Sign in</button>
        </form>
    </div>
</section>
@endsection
