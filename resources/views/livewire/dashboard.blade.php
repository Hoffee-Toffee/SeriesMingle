@push('styles')
    <link rel="stylesheet" href="{{ asset('react-mapped/styles/dash.css') }}">
@endpush
<div id="dashboard">
    @include('components.react-mapped.nav-dashboard')
    <main>
        <h1>Dashboard</h1>
        <div id="contextMenu" wire:ignore>
            <button id="deleteProjectButton" type="button" data-opens="deletePopup">Delete Project</button>
            <button id="leaveProjectButton" type="button" data-opens="leavePopup">Leave Project</button>
            <button type="button" data-action="cloneProject">Clone Project</button>
        </div>
        <div id="deletePopup" wire:ignore>
            <div>
                <p>Delete <span></span>?</p>
                <button type="button" data-action="deleteProject">Yes</button>
                <button type="button" data-action="dismiss">No</button>
            </div>
        </div>
        <div id="leavePopup" wire:ignore>
            <div>
                <p>Leave <span></span>?</p>
                <button type="button" data-action="leaveProject">Yes</button>
                <button type="button" data-action="dismiss">No</button>
            </div>
        </div>
        <div id="your-projects" class="projects-list">
            <h2>Your Projects</h2>
            @forelse($ownedProjects as $project)
                @include('livewire.partials.project-card', ['project' => $project, 'isOwner' => true])
            @empty
                <p>No Projects</p>
            @endforelse
            <button id="create-new" type="button" wire:click="createProject">Create Project</button>
        </div>
        <div id="shared-projects" class="projects-list">
            <h2>Shared Projects</h2>
            @forelse($joinedProjects as $project)
                @include('livewire.partials.project-card', ['project' => $project, 'isOwner' => false])
            @empty
                <p>No Shared Projects</p>
            @endforelse
        </div>
    </main>
</div>

@script
<script>
    const contextMenu = document.getElementById('contextMenu');
    const popups = ['deletePopup', 'leavePopup'].map((id) => document.getElementById(id));

    // Mirrors ProjectCard.tsx: place the menu beside the icon, flipping when it would leave the viewport.
    function positionContextMenu(icon) {
        const rect = icon.getBoundingClientRect();
        const posX = window.scrollX + rect.left + 25;
        const posY = window.scrollY + rect.top;
        const windowWidth = window.innerWidth + window.scrollX;
        const windowHeight = window.innerHeight + window.scrollY;
        const menuWidth = contextMenu.offsetWidth;
        const menuHeight = contextMenu.offsetHeight;
        const flipX = windowWidth - posX - menuWidth < 5;
        const flipY = windowHeight - posY - menuHeight < 5;

        contextMenu.style.left = (flipX ? posX - menuWidth - 25 : posX) + 'px';
        contextMenu.style.top = (flipY ? posY - menuHeight : posY) + 'px';
    }

    function openContextMenu(icon) {
        positionContextMenu(icon);
        contextMenu.dataset.id = icon.dataset.projectId;
        contextMenu.setAttribute('data-isOwner', icon.dataset.owner);
        popups.forEach((popup) => (popup.querySelector('p > span').textContent = icon.dataset.projectTitle));
        contextMenu.classList.add('show');
    }

    document.addEventListener('mouseover', (event) => {
        const icon = event.target.closest('#dashboard .project-container .fa-ellipsis-vertical');
        if (icon) openContextMenu(icon);
    });
    document.addEventListener('mouseout', (event) => {
        if (event.target.closest('#dashboard .project-container .fa-ellipsis-vertical')) contextMenu.classList.remove('show');
    });
    document.addEventListener('click', (event) => {
        const icon = event.target.closest('#dashboard .project-container .fa-ellipsis-vertical');
        if (icon) {
            event.preventDefault();
            event.stopPropagation();
            openContextMenu(icon);
        }
    }, true);
    document.addEventListener('keydown', (event) => {
        const icon = event.target.closest?.('#dashboard .project-container .fa-ellipsis-vertical');
        if (icon && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            openContextMenu(icon);
            [...contextMenu.querySelectorAll('button')].find((button) => button.offsetParent !== null)?.focus();
        }
    });

    contextMenu.addEventListener('click', (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.dataset.opens) document.getElementById(button.dataset.opens).classList.add('show');
        if (button.dataset.action === 'cloneProject') $wire.cloneProject(contextMenu.dataset.id);
        contextMenu.classList.remove('show');
    });

    popups.forEach((popup) => popup.addEventListener('click', (event) => {
        const action = event.target.closest('button')?.dataset.action;
        if (!action) return;
        if (action !== 'dismiss') $wire[action](contextMenu.dataset.id);
        popup.classList.remove('show');
    }));
</script>
@endscript
