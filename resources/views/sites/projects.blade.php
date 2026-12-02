@extends('layouts.app')

@section('title', 'Projects')

@section('content')
<main class="min-h-screen bg-[#f5f6f4] px-4 py-10 text-[#172321] sm:px-6">
    <div class="mx-auto max-w-5xl">
        <a class="text-sm font-medium text-[#075b50] underline" href="{{ route('sites.design', ['tenantId' => $site->id]) }}">← Site design</a>
        <h1 class="mt-6 text-3xl font-semibold">Projects for {{ $site->store_name }}</h1>
        <p class="mt-2 text-[#4b5a57]">Publish real work or case studies to show visitors on your website.</p>
        @if (session('status')) <p role="status" class="mt-5 rounded-lg bg-green-100 p-4 text-green-900">{{ session('status') }}</p> @endif
        @if ($errors->any())<div role="alert" class="mt-5 rounded-lg bg-red-100 p-4 text-red-900"><p class="font-semibold">Please fix these fields:</p><ul class="mt-2 list-disc pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <section class="rounded-xl bg-white p-6 shadow-sm"><h2 class="text-xl font-semibold">Your work</h2>
                @if ($projects->isEmpty())<p class="mt-4 text-[#4b5a57]">No projects yet. Add one using the form.</p>
                @else<ul class="mt-5 divide-y divide-[#d7dfdc]">@foreach ($projects as $project)<li class="py-4"><h3 class="font-semibold">{{ $project->title }}</h3><p class="mt-1 text-sm text-[#4b5a57]">{{ $project->status === 'published' ? 'Published' : 'Draft' }} · {{ $project->summary }}</p><a class="mt-1 inline-block text-sm font-medium text-[#075b50] underline" href="{{ route('sites.projects.edit', ['tenantId' => $site->id, 'projectId' => $project->id]) }}">Edit project</a></li>@endforeach</ul>@endif
            </section>
            <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('sites.projects.update', ['tenantId' => $site->id, 'projectId' => $editing->id]) : route('sites.projects.store', ['tenantId' => $site->id]) }}" class="h-fit rounded-xl bg-white p-6 shadow-sm">@csrf @if($editing) @method('PUT') @endif
                <h2 class="text-xl font-semibold">{{ $editing ? 'Edit project' : 'Add project' }}</h2><div class="mt-5 space-y-4"><label class="block"><span class="font-medium">Project image</span><span class="mt-1 block text-sm text-[#4b5a57]">JPG, PNG or WebP, up to 5 MB.</span>@if($editing?->image_path)<img class="mt-2 h-32 w-full rounded-lg object-cover" src="{{ asset('storage/'.$editing->image_path) }}" alt="Current project image">@endif<input class="mt-2 w-full" type="file" name="image" accept="image/jpeg,image/png,image/webp">@error('image')<span class="studio-error">{{ $message }}</span>@enderror</label>
                    <label class="block"><span class="font-medium">Title</span><input class="mt-1 w-full rounded-md border border-[#6d7976] p-3" name="title" maxlength="160" required value="{{ old('title', $editing?->title) }}"></label>
                    <label class="block"><span class="font-medium">Short summary</span><textarea class="mt-1 w-full rounded-md border border-[#6d7976] p-3" name="summary" maxlength="360" rows="2" required>{{ old('summary', $editing?->summary) }}</textarea></label>
                    <label class="block"><span class="font-medium">Project story</span><textarea class="mt-1 w-full rounded-md border border-[#6d7976] p-3" name="body" maxlength="10000" rows="6" required>{{ old('body', $editing?->body) }}</textarea></label>
                    <label class="block"><span class="font-medium">Visibility</span><select class="mt-1 w-full rounded-md border border-[#6d7976] p-3" name="status"><option value="draft" {{ old('status', $editing?->status) === 'draft' ? 'selected' : '' }}>Draft</option><option value="published" {{ old('status', $editing?->status) === 'published' ? 'selected' : '' }}>Published</option></select></label>
                </div><button class="mt-6 min-h-11 rounded-md bg-[#075b50] px-5 py-2 font-semibold text-white" type="submit">{{ $editing ? 'Update project' : 'Save project' }}</button>
                @if($editing)<a class="mt-3 inline-block text-sm text-[#075b50] underline" href="{{ route('sites.projects', ['tenantId' => $site->id]) }}">Cancel editing</a>@endif
            </form>
        </div>
    </div>
</main>
@endsection
