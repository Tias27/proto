@extends('errors.layout')
@section('code', '403')
@section('title', 'Akses ditolak')
@section('message'){{ $exception->getMessage() && $exception->getMessage() !== 'This action is unauthorized.' ? $exception->getMessage() : 'Anda tidak memiliki akses ke halaman ini.' }}@endsection
