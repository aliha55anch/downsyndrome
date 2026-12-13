@extends('layouts.auth')
@section('title', 'Confirm account deletion')
@section('shell_class', 'auth-shell--simple')
@section('role_label', 'Account security')
@section('form_heading', 'Delete your account?')
@section('form_subheading', 'This permanently deletes your account. Accounts with retained appointment, payment or verification records cannot be deleted here.')
@section('content')
<form method="POST" action="{{ $confirmationUrl }}" class="auth-form">
    @csrf
    <button type="submit" class="btn btn-blue">Permanently delete my account</button>
    <a href="{{ url('/') }}" class="btn btn-outline">Cancel</a>
</form>
@endsection
