@extends('layouts.dashboard')

@section('title', 'RMEA Quarterly Reporting Template — SmartApp')

@section('content')
    <div class="page-header">
        <h1>RMEA Quarterly Reporting Template</h1>
    </div>

    <livewire:osds-rmea-editor />
@endsection
