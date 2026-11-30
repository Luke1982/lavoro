@extends('emails.layouts.frame')

@section('legacy', 'emails.legacy.bare')

@section('content')
    {!! $body !!}
@endsection
