@extends('admin.layout')
@section('title', 'Sign in')
@section('content')
<section class="panel narrow">
    <h1>Admin sign in</h1>
    <form method="post" action="/admin/login" class="fields">
        @csrf
        <label>Email <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username"></label>
        <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
        <button>Sign in</button>
    </form>
</section>
@endsection
