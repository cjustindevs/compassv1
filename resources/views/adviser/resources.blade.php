@extends('layouts.app')

@section('title', 'COMPASS – Resources')

@push('styles')
<style>
        /* One toolbar: a wide search, the category dropdown, then Search. */
        .ui-filter-bar.resource-toolbar { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto; align-items: end; }
        .ui-filter-bar.resource-toolbar > .ui-field { min-width: 0; }
        @media (max-width: 600px) { .ui-filter-bar.resource-toolbar { grid-template-columns: minmax(0, 1fr); } }
        /* Card details and actions sit at the bottom of every card so they line up across a row. */
        .resource-card-foot { margin-top: auto; display: grid; gap: 10px; padding-top: 10px; border-top: 1px solid #edf2ef; }
        .resource-badges { gap: 6px; }
        .resource-card-foot .ui-icon-actions > form { display: inline-flex; width: auto; container-type: normal; }

        .adviser-resource-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
        @media (max-width: 1280px) { .adviser-resource-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 1024px) { .adviser-resource-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 600px) { .adviser-resource-grid { grid-template-columns: minmax(0, 1fr); } }
        .resource-history { font-size: 14px; }
        .resource-history .review-history > h3 { display: none; }
        .resource-card {
            background: white; border: 1px solid #E5E7EB; border-radius: 18px;
            padding: 20px; transition: all 0.2s; display: flex; flex-direction: column; gap: 10px;
        }
        .resource-card:hover { border-color: #04A052; box-shadow: none; transform: translateY(-2px); }
        .resource-card .icon-box {
            width: 48px; height: 48px; border-radius: 14px; background: #EAF8F0;
            display: flex; align-items: center; justify-content: center; font-size: 20px;
        }
        .category-tag { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #027039; }

        .form-input {
            width: 100%; padding: 10px 14px; border: 1px solid #E5E7EB;
            border-radius: 12px; font-size: 14px; outline: none; transition: border-color 0.15s;
        }
        .form-input:focus { border-color: #04A052; }
        .form-label { font-size: 12px; font-weight: 600; color: #4B5563; margin-bottom: 6px; display: block; }

        .modal-backdrop {
            display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.35);
            z-index: 300; align-items: center; justify-content: center; padding: 16px;
        }
        .modal-backdrop.active { display: flex; }
        .modal-box { background: white; border-radius: 20px; padding: 24px; width: 100%; max-width: 560px; max-height: 90vh; overflow-y: auto; }

        .flash-success { background: #EAF8F0; color: #027039; border: 1px solid #D0F0D8; border-radius: 12px; padding: 12px 16px; font-size: 14px; font-weight: 500; margin-bottom: 16px; }
    </style>
@endpush

@section('content')
<div class="adviser-page-content">
        <x-ui.page-header title="Resources" description="Manage the self-help content library">
            <x-slot:actions>
                <a class="btn-secondary" href="{{ route('adviser.resources',['section'=>'emergency']) }}">Manage emergency contacts</a>
                <button type="button" class="btn-primary" id="openAddModal"><x-ui-icon name="plus" /> Add resource</button>
            </x-slot:actions>
        </x-ui.page-header>

        @if(session('success'))
            <div class="flash-success" role="status"> {{ session('success') }}</div>
        @endif

        @if($errors->any())<div role="alert" class="ui-notice">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif

        <x-ui.kpi-grid>
            <x-ui.kpi icon="book-open" label="Total Resources" :value="$stats['total']" tone="neutral" />
            <x-ui.kpi icon="globe" label="Published" :value="$stats['published']" tone="green" />
            <x-ui.kpi icon="eye" label="Total Views" :value="number_format($stats['views'])" tone="blue" />
            <x-ui.kpi icon="star" label="Featured" :value="$stats['featured']" tone="amber" />
        </x-ui.kpi-grid>

        <x-ui.tabs label="Resource lists" :items="[
            ['label' => 'Current', 'href' => route('adviser.resources'), 'active' => $resourceView === 'current'],
            ['label' => 'Archived', 'href' => route('adviser.resources', ['view' => 'archived']), 'active' => $resourceView === 'archived', 'count' => $archivedCount],
        ]" />

        <x-ui.filter-bar :action="route('adviser.resources')" class="resource-toolbar" aria-label="Resource filters">
            @if($resourceView === 'archived')<input type="hidden" name="view" value="archived">@endif
            <x-ui.field label="Search" for="resourceSearch" class="resource-toolbar-search"><input id="resourceSearch" type="text" name="search" data-control="search" value="{{ request('search') }}" placeholder="Search resources..."></x-ui.field>
            <x-ui.field label="Category" for="resourceCategory"><select id="resourceCategory" name="category" data-control="select"><option value="all">All categories</option>@foreach($categories as $category)<option value="{{ $category }}" @selected(request('category') === $category)>{{ ucfirst($category) }}</option>@endforeach</select></x-ui.field>
            <x-slot:buttons><button type="submit" class="btn-primary"><x-ui-icon name="search" /> Search</button></x-slot:buttons>
        </x-ui.filter-bar>

        <!-- Resource Grid -->
        @if($resources->isNotEmpty())
            <div class="adviser-resource-grid">
                @foreach($resources as $resource)
                    @php($reviewOverdue = ! $resource->archived_at && $resource->review_date && $resource->review_date < now('Asia/Manila')->toDateString())
                    <div class="resource-card">
                        <p class="category-tag">{{ $resource->category }}</p>
                        <div class="ui-badge-row resource-badges">
                            @if($resource->archived_at)
                                <x-ui.badge tone="neutral">Archived</x-ui.badge>
                            @elseif($resource->is_published)
                                <x-ui.badge tone="green">Published</x-ui.badge>
                            @else
                                <x-ui.badge tone="neutral">Unpublished</x-ui.badge>
                            @endif
                            @if($resource->is_featured)<x-ui.badge tone="amber">Featured</x-ui.badge>@endif
                            @if($reviewOverdue)<x-ui.badge tone="red">Review overdue</x-ui.badge>@endif
                        </div>

                        <h3 class="font-bold text-gray-800 leading-snug">{{ $resource->title }}</h3>
                        <p class="text-sm text-gray-500 leading-relaxed line-clamp-2">{{ $resource->description }}</p>

                        <div class="resource-card-foot">
                        <div class="flex items-center gap-3 text-xs text-gray-400 flex-wrap">
                            <span>{{ ucfirst($resource->visibility) }}</span>
                            @if($resource->duration)
                                <span> {{ $resource->duration }}</span>
                            @endif
                            <span class="capitalize"> {{ $resource->difficulty_label }}</span>
                            <span>{{ number_format($resource->views_count) }} views</span>
                            @if($resource->saved_count > 0)
                                <span>{{ $resource->saved_count }} saved</span>
                            @endif
                        </div>

                        <div class="ui-icon-actions mt-1">
                            <x-ui.icon-button icon="edit" label="Edit resource" class="edit-resource"
                                    data-id="{{ $resource->id }}"
                                    data-title="{{ $resource->title }}"
                                    data-description="{{ $resource->description }}"
                                    data-category="{{ $resource->category }}"
                                    data-duration="{{ $resource->duration }}"
                                    data-difficulty="{{ $resource->difficulty }}"
                                    data-icon="{{ $resource->icon }}"
                                    data-tags="{{ is_array($resource->tags) ? implode(', ', $resource->tags) : '' }}"
                                    data-featured="{{ $resource->is_featured ? '1' : '0' }}"
                                    data-published="{{ $resource->is_published ? '1' : '0' }}"
                                    data-visibility="{{ $resource->visibility }}" data-review="{{ $resource->review_date }}" data-content="{{ $resource->content }}" />
                            @unless($resource->archived_at)
                            <form class="form-maximized" method="POST" action="{{ route('adviser.resources.destroy', ['id' => $resource->id]) }}"
                                  data-confirm="Archive resource?"
                                  data-confirm-message="This resource will be hidden; version history will remain available."
                                  data-confirm-text="Archive"
                                  data-confirm-class="bg-red-600 hover:bg-red-700 focus:ring-red-500">
                                @csrf
                                @method('DELETE')
                                <x-ui.icon-button icon="archive" label="Archive resource" type="submit" tone="danger" />
                            </form>
                            @endunless
                            <x-ui.icon-button icon="clock" label="Update history" data-dialog-open="history-{{ $resource->id }}" />
                        </div>
                        </div>
                        <dialog id="history-{{ $resource->id }}" class="workflow-dialog" aria-labelledby="history-title-{{ $resource->id }}">
                            <header class="workflow-dialog__header"><div><h2 id="history-title-{{ $resource->id }}">Update history</h2><p>{{ $resource->title }}</p></div><button type="button" data-dialog-close aria-label="Close"><x-ui-icon name="close" /></button></header>
                            <div class="workflow-dialog__body resource-history"><x-supervision-history :record="$resource" /></div>
                        </dialog>
                    </div>
                @endforeach
            </div>

            <div class="mt-6">
                {{ $resources->links('vendor.pagination.compass', ['noun' => 'resources']) }}
            </div>
        @else
            <x-ui.empty title="No resources found" text="Try a different search or add a new resource." />
        @endif

        <!-- Footer -->
        <div class="mt-8 text-center text-sm text-gray-400 border-t border-gray-200 pt-6">

            Quality supervision leads to quality support.
        </div>
</div>
    <!-- Bottom Navigation -->
    <!-- Add / Edit Modal -->
    <div class="modal-backdrop" id="resourceModal">
        <div class="modal-box">
            <div class="flex items-center justify-between mb-4">
                <h2 class="ui-card-title" id="modalTitle">Add Resource</h2>
                <button type="button" class="btn-secondary" id="closeModal" aria-label="Close dialog" title="Close dialog"><x-ui-icon name="close"  /></button>
            </div>

            <form class="form-maximized" method="POST" action="{{ route('adviser.resources.store') }}" id="resourceForm">
                @csrf
                <input type="hidden" name="_method" value="POST">
<label class="block text-sm mb-3">Visibility<select name="visibility" class="form-input"><option value="public">Public resource library</option><option value="internal">Adviser-only reference</option></select></label>
<label class="block text-sm mb-3">Next review date<input type="date" name="review_date" class="form-input" min="{{ \App\Rules\NotPastDate::today() }}" data-today="{{ \App\Rules\NotPastDate::today() }}"></label>
<label class="block text-sm mb-3">Change reason<input name="change_reason" maxlength="1000" class="form-input"></label>
                <div class="mb-4">
                    <label class="form-label">Title *</label>
                    <input type="text" name="title" required maxlength="255" class="form-input" placeholder="e.g. Breathing exercise guide">
                </div>
                <div class="mb-4">
                    <label class="form-label">Description</label>
                    <textarea name="description" rows="2" class="form-input" placeholder="Short summary shown in the library"></textarea>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="form-label">Category *</label>
                        <select name="category" class="form-input" id="categorySelect">
                            @foreach(['article', 'video', 'tool', 'guide', 'meditation', 'exercise'] as $cat)
                                <option value="{{ $cat }}">{{ ucfirst($cat) }}</option>
                            @endforeach
                            @foreach($categories as $category)
                                @if(!in_array($category, ['article', 'video', 'tool', 'guide', 'meditation', 'exercise'], true))
                                    <option value="{{ $category }}">{{ ucfirst($category) }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Icon class</label>
                        <input type="text" name="icon" maxlength="50" class="form-input" placeholder="e.g. fa-book-open">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="form-label">Duration</label>
                        <input type="text" name="duration" maxlength="50" class="form-input" placeholder="e.g. 10 min">
                    </div>
                    <div>
                        <label class="form-label">Difficulty</label>
                        <select name="difficulty" class="form-input">
                            <option value="beginner">Beginner</option>
                            <option value="intermediate">Intermediate</option>
                            <option value="advanced">Advanced</option>
                        </select>
                    </div>
                </div>
                <div class="mb-4">
                    <label class="form-label">Tags (comma separated)</label>
                    <input type="text" name="tags" maxlength="255" class="form-input" placeholder="e.g. anxiety, breathing, mindfulness">
                </div>
                <div class="mb-4">
                    <label class="form-label">Content</label>
                    <textarea name="content" rows="4" class="form-input" placeholder="Full content or link"></textarea>
                </div>
                <div class="flex items-center gap-6 mb-6">
                    <label class="flex items-center gap-2 cursor-pointer text-sm text-gray-600">
                        <input type="checkbox" name="is_featured" value="1" class="accent-[#04A052]"> Featured
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer text-sm text-gray-600">
                        <input type="checkbox" name="is_published" value="1" checked class="accent-[#04A052]"> Published
                    </label>
                </div>
                <button type="submit" class="btn-primary w-full justify-center"><x-ui-icon name="save"  /> Save Resource</button>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
// ── Add / Edit modal ──
            const modal = document.getElementById('resourceModal');
            const form = document.getElementById('resourceForm');
            const modalTitle = document.getElementById('modalTitle');

            function openModal() {
                modal.classList.add('active');
            }

            document.getElementById('openAddModal').addEventListener('click', function () {
                form.action = @json(route('adviser.resources.store'));
                form.method = 'POST';
                modalTitle.textContent = 'Add Resource';
                form.reset();
                form.querySelector('[name="_method"]').value = 'POST';
                form.querySelector('[name="is_published"]').checked = true;
                openModal();
            });

            document.getElementById('closeModal').addEventListener('click', function () {
                modal.classList.remove('active');
            });
            modal.addEventListener('click', function (e) {
                if (e.target === modal) modal.classList.remove('active');
            });

            document.querySelectorAll('.edit-resource').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const d = btn.dataset;
                    form.action = @json(route('adviser.resources.update', ['id' => '__ID__'])).replace('__ID__', d.id);
                    modalTitle.textContent = 'Edit Resource';
                    form.querySelector('[name="_method"]').value = 'PUT';
                    form.querySelector('[name="title"]').value = d.title || '';
                    form.querySelector('[name="description"]').value = d.description || '';
                    form.querySelector('[name="category"]').value = d.category || 'article';
                    form.querySelector('[name="icon"]').value = d.icon || '';
                    form.querySelector('[name="duration"]').value = d.duration || '';
                    form.querySelector('[name="difficulty"]').value = d.difficulty || 'beginner';
                    form.querySelector('[name="tags"]').value = d.tags || '';
                    form.querySelector('[name="content"]').value = d.content || '';
                    form.querySelector('[name="is_featured"]').checked = d.featured === '1';
                    form.querySelector('[name="is_published"]').checked = d.published === '1';
                    openModal();
                });
            });
        });
    </script>
<script>document.querySelectorAll('.edit-resource').forEach(button=>button.addEventListener('click',()=>{const form=document.getElementById('resourceForm');form.elements.visibility.value=button.dataset.visibility||'public';form.elements.review_date.value=button.dataset.review||'';const review=form.elements.review_date;review.min=review.value&&review.value<review.dataset.today?review.value:review.dataset.today;}));</script>
@endsection
