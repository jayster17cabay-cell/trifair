@extends('layouts.tfrb-officer')

@section('title', 'Complaints')

@section('content')
    @php $routePrefix = 'tfrb-officer'; $readOnly = true; @endphp
    @include('partials.admin.complaints')
@endsection
