@extends('layouts.dashboard')

@section('title', $title.' — SmartApp')

@section('content')
    <div class="page-header">
        <h1>{{ $title }}</h1>
    </div>

    <section class="card">
        <div class="card-body">
            <p>{{ $description }}</p>
            <p class="card-text">This is a placeholder page. The resource file or content has not been added yet.</p>
        </div>
    </section>
@endsection
