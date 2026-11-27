@php($projectTitle = $project->title ?: 'Untitled Schedule')
<a href="{{ route('project.show', $project->id) }}" wire:key="project-card-{{ $project->id }}">
    <div class="project-container">
        <h2>{{ $projectTitle }}<i class="fa-solid fa-ellipsis-vertical" tabindex="0" role="button" aria-label="Project actions"
                data-project-id="{{ $project->id }}" data-project-title="{{ $projectTitle }}"
                data-owner="{{ $isOwner ? 'true' : 'false' }}"></i></h2>
        <p>{{ $project->description ?: 'No Description' }}</p>
    </div>
</a>
