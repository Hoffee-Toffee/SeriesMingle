@if(config('services.firebase.key'))
    <div hidden data-url="{{ route('auth.firebase') }}" data-firebase="{{ json_encode([
        'apiKey' => config('services.firebase.key'),
        'authDomain' => config('services.firebase.project_id').'.firebaseapp.com',
        'projectId' => config('services.firebase.project_id'),
    ]) }}"></div>
    @vite(['resources/js/login.js'])
@endif
