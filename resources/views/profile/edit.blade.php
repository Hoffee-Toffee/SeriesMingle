<x-app-layout>
    @push('styles')
        <link rel="stylesheet" href="{{ asset('react-mapped/styles/login.css') }}">
    @endpush
    @php($hasPassword = $user->password !== null)
    @include('components.react-mapped.nav-dashboard')
    <div id="login">
        <main style="color: white">
            <h1>Account</h1>
            <p>Signed in as {{ $user->email }}</p>
            @if(session('status') === 'password-updated')
                <p role="status">Your password has been changed.</p>
            @endif
            @if($hasPassword)
                <form method="POST" action="{{ route('password.update') }}">
                    @csrf
                    @method('put')
                    <fieldset id="login-form">
                        <legend><h2>Change Password</h2></legend>
                        <input type="password" name="current_password" placeholder="Current password" aria-label="Current password" required autocomplete="current-password">
                        <input type="password" name="password" placeholder="New password" aria-label="New password" required autocomplete="new-password">
                        <input type="password" name="password_confirmation" placeholder="Confirm password" aria-label="Confirm password" required autocomplete="new-password">
                        @if($errors->updatePassword->any())
                            <p class="error-message">{{ $errors->updatePassword->first() }}</p>
                        @endif
                        <button id="submit" type="submit"><h3>Save Password</h3></button>
                    </fieldset>
                </form>
            @else
                <p>You sign in with Google.</p>
            @endif
            <form method="POST" action="{{ route('profile.destroy') }}">
                @csrf
                @method('delete')
                <fieldset id="login-form">
                    <legend><h2>Delete Account</h2></legend>
                    <p>This deletes your schedules too, and can't be undone.</p>
                    @if($hasPassword)
                        <input type="password" name="password" placeholder="Password" aria-label="Password" required autocomplete="current-password">
                    @else
                        <input type="email" name="email" placeholder="Type your email to confirm" aria-label="Type your email to confirm" required autocomplete="off">
                    @endif
                    @if($errors->userDeletion->any())
                        <p class="error-message">{{ $errors->userDeletion->first() }}</p>
                    @endif
                    <button id="submit" type="submit"><h3>Delete Account</h3></button>
                </fieldset>
            </form>
        </main>
    </div>
</x-app-layout>
