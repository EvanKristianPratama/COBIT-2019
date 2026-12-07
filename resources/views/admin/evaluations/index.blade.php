@extends('layouts.admin')

@section('admin_title', 'Manage Assessment')

@section('admin_content')
    @include('assessment.partials.evaluation-directory', [
        'isAdminConsole' => true,
        'filterActionRoute' => route('admin.assessments.index'),
    ])
@endsection
