@extends('errors.layout')
@section('code', '409')
@section('title', 'Konflik status')
@section('message'){{ $exception->getMessage() ?: 'Tindakan tidak dapat dilakukan pada status laporan saat ini.' }}@endsection
