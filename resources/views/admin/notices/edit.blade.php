@extends('layouts.admin')
@section('title', __('notices.edit'))

@section('content')
<div class="space-y-6">
    <x-admin.page-header :title="__('notices.edit')"
                         :description="$notice->text('title')"
                         :crumbs="[['label' => __('menus.recruitment')], ['label' => __('notices.title'), 'url' => route('admin.notices.index')], ['label' => __('messages.edit')]]">
        <a href="{{ route('announcements.notices.show', $notice) }}" target="_blank" rel="noopener" class="btn btn-secondary">{{ __('messages.view') }}</a>
    </x-admin.page-header>

    <form method="POST" action="{{ route('admin.notices.update', $notice) }}" enctype="multipart/form-data" novalidate>
        @csrf @method('PUT')
        @include('admin.notices._form')
    </form>
</div>
@endsection
