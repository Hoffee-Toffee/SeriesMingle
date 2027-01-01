<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot Password | SeriesMingle</title>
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
                <form method="POST" action="{{ route('password.email') }}">
                    @csrf
                    <fieldset id="login-form">
                        <legend><h2>Forgot Password</h2></legend>
                        <input type="email" id="email" name="email" placeholder="Email" value="{{ old('email') }}" required autocomplete="email" autofocus>
                        @if(session('status'))
                            <p role="status">{{ session('status') }}</p>
                        @endif
                        @if($errors->any())
                            <p class="error-message">{{ $errors->first() }}</p>
                        @endif
                        <button id="submit" type="submit"><h3>Email Me a Link</h3></button>
                    </fieldset>
                </form>
                <span>Remembered it? <a href="{{ route('login') }}">Sign In</a></span>
            </main>
        </div>
    </div>
</body>
</html>
