@extends('layouts.admin')
@section('title', __('notices.add'))

@section('content')
<div class="space-y-6">
    <x-admin.page-header :title="__('notices.add')"
                         :description="__('notices.intro')"
                         :crumbs="[['label' => __('menus.recruitment')], ['label' => __('notices.title'), 'url' => route('admin.notices.index')], ['label' => __('messages.create')]]" />

    <form method="POST" action="{{ route('admin.notices.store') }}" enctype="multipart/form-data" novalidate>
        @csrf
        @include('admin.notices._form')
    </form>
</div>
@endsection
