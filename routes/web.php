<?php

use App\Livewire\Dashboard;
use App\Livewire\ProjectEditor;
use App\Models\Project;
use App\Models\User;
use App\Services\ScheduleGeneratorService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function (ScheduleGeneratorService $scheduleGenerator) {
    $examplePath = base_path('client/files/example.json');
    $example = file_exists($examplePath) ? json_decode(file_get_contents($examplePath), true) : [];

    $scheduleData = $scheduleGenerator->generate(
        $example['layers'] ?? [],
        $example['data'] ?? [],
        'normal',
        null,
        $example['titles'] ?? [],
        0,
        0,
        true,
        false
    );

    if (isset($scheduleData['colors']['movie'][0]['color'], $scheduleData['colors']['movie'][1]['color'])) {
        $c0 = $scheduleData['colors']['movie'][0]['color'];
        $scheduleData['colors']['movie'][0]['color'] = $scheduleData['colors']['movie'][1]['color'];
        $scheduleData['colors']['movie'][1]['color'] = $c0;
    }

    return view('home', [
        'exampleSchedule' => $scheduleData,
    ]);
})->name('home');

Route::get('/sitemap.xml', function () {
    $projects = Project::select('id', 'updated_at')->get();

    $content = '<?xml version="1.0" encoding="UTF-8"?>';
    $content .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    $content .= '<url><loc>'.url('/').'</loc><changefreq>weekly</changefreq><priority>1.0</priority></url>';
    $content .= '<url><loc>'.url('/login').'</loc><changefreq>monthly</changefreq><priority>0.5</priority></url>';

    foreach ($projects as $p) {
        $content .= '<url>';
        $content .= '<loc>'.url('/project/'.$p->id).'</loc>';
        $content .= '<lastmod>'.$p->updated_at->toAtomString().'</lastmod>';
        $content .= '<changefreq>weekly</changefreq>';
        $content .= '<priority>0.8</priority>';
        $content .= '</url>';
    }

    $content .= '</urlset>';

    return response($content, 200)->header('Content-Type', 'text/xml');
});

Route::get('/__dev/auth', function () {
    abort_unless(config('app.env') === 'local', 404);

    $email = config('app.local_auth_email');

    abort_unless(is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL), 404);

    $user = User::query()->where('email', $email)->firstOrFail();

    Auth::login($user);
    request()->session()->regenerate();

    return redirect()->route('dashboard');
})->middleware('guest')->name('dev.auth');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');
    Route::get('/project/{project}', ProjectEditor::class)->name('project.show');
    Route::get('/projects/{project}', function (Project $project) {
        $parameters = ['project' => $project->id] + request()->query();

        return redirect()->route('project.show', $parameters, 301);
    })->name('projects.show');
});

require __DIR__.'/auth.php';

Route::fallback(fn () => response()->view('errors.404', [], 404));
