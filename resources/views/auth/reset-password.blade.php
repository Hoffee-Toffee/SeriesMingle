<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New Password | SeriesMingle</title>
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/app.css') }}">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/theme.css') }}">
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/login.css') }}">
    @vite(['resources/js/app.js'])
</head>
<body>
@include('components.react-mapped.loading')
    <div id="app">
        <div id="login">
            <main>
                <img src="{{ asset('react-mapped/assets/icons/icon.png') }}" alt="Series Mingle logo" id="logo">
                <h1><span>Series</span><span>Mingle</span></h1>
                <form method="POST" action="{{ route('password.store') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $request->route('token') }}">
                    <fieldset id="login-form">
                        <legend><h2>New Password</h2></legend>
                        <input type="email" id="email" name="email" placeholder="Email" value="{{ old('email', $request->email) }}" required autocomplete="email">
                        <input type="password" id="password" name="password" placeholder="New password" required autocomplete="new-password" autofocus>
                        <input type="password" id="password_confirmation" name="password_confirmation" placeholder="Confirm password" required autocomplete="new-password">
                        @if($errors->any())
                            <p class="error-message">{{ $errors->first() }}</p>
                        @endif
                        <button id="submit" type="submit"><h3>Save Password</h3></button>
                    </fieldset>
                </form>
            </main>
        </div>
    </div>
</body>
</html>
