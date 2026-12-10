@extends('teacher.layout')

@section('title', $student->first_name . ' ' . $student->last_name)

@section('content')
    @include('students._profile')
@endsection
