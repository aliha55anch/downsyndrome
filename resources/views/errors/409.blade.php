@extends('errors.layout')
@section('title', 'Action not available')
@section('heading', 'This action is not available right now')
@section('message', $exception->getMessage() ?: 'This item has changed and the action can no longer be completed. Go back, refresh the page and try again.')
