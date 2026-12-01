@extends('layouts.admin')

@section('title', 'Admin Dashboard')

@section('content')
<div class="page-title admin-dashboard-heading">
    <span class="eyebrow">Platform overview</span>
    <h1>Admin dashboard</h1>
    <p>Users, professional applications and platform activity at a glance.</p>
</div>

<section class="admin-stat-group" aria-labelledby="admin-stats-people">
    <h2 id="admin-stats-people">People</h2>
    <div class="admin-stat-grid admin-stat-grid--3">
        <a class="admin-stat-card" href="{{ route('admin.users.index') }}" aria-label="View all users"><h3>Total users</h3><p class="big-number">{{ $totalUsers }}</p></a>
        <a class="admin-stat-card" href="{{ route('admin.users.index', ['role' => 'parent']) }}" aria-label="View parent accounts"><h3>Parents</h3><p class="big-number">{{ $totalParents }}</p></a>
        <a class="admin-stat-card" href="{{ route('admin.users.index', ['role' => 'doctors']) }}" aria-label="View doctor accounts"><h3>Doctor accounts</h3><p class="big-number">{{ $totalDoctors }}</p></a>
    </div>
</section>

<section class="admin-stat-group" aria-labelledby="admin-stats-applications">
    <h2 id="admin-stats-applications">Doctor applications</h2>
    <div class="admin-stat-grid admin-stat-grid--5">
        <a class="admin-stat-card" href="{{ route('admin.doctors.index', ['status' => 'pending']) }}" aria-label="View pending doctor applications"><h3>Pending</h3><p class="big-number">{{ $pendingDoctors }}</p></a>
        <a class="admin-stat-card" href="{{ route('admin.doctors.index', ['status' => 'under_review']) }}" aria-label="View doctor applications under review"><h3>Under review</h3><p class="big-number">{{ $underReviewDoctors }}</p></a>
        <a class="admin-stat-card" href="{{ route('admin.doctors.index', ['status' => 'approved']) }}" aria-label="View approved doctors"><h3>Approved</h3><p class="big-number">{{ $approvedDoctors }}</p></a>
        <a class="admin-stat-card" href="{{ route('admin.doctors.index', ['status' => 'rejected']) }}" aria-label="View rejected doctor applications"><h3>Rejected</h3><p class="big-number">{{ $rejectedDoctors }}</p></a>
        <a class="admin-stat-card" href="{{ route('admin.doctors.index', ['status' => 'suspended']) }}" aria-label="View suspended doctors"><h3>Suspended</h3><p class="big-number">{{ $suspendedDoctors }}</p></a>
    </div>
</section>

<div class="admin-dashboard-lower">
    <section class="admin-stat-group" aria-labelledby="admin-stats-content">
        <h2 id="admin-stats-content">Content and messages</h2>
        <div class="admin-stat-grid admin-stat-grid--2">
            <a class="admin-stat-card" href="{{ route('admin.messages.index') }}" aria-label="View all contact messages"><h3>Contact messages</h3><p class="big-number">{{ $totalContactMessages }}</p><p class="admin-stat-note">{{ $unreadContactMessages }} unread</p></a>
            <a class="admin-stat-card" href="{{ route('admin.activities.index') }}" aria-label="View activities"><h3>Activities</h3><p class="big-number">{{ $totalActivities }}</p><p class="admin-stat-note">{{ $publishedActivities }} published</p></a>
        </div>
    </section>

    <section class="admin-dashboard-actions" aria-labelledby="admin-quick-access">
        <h2 id="admin-quick-access">Quick access</h2>
        <nav class="admin-dashboard-links" aria-label="Platform management">
            <a href="{{ route('admin.doctors.index') }}">Review doctor applications</a>
            <a href="{{ route('admin.appointments.index') }}">Manage appointments</a>
            <a href="{{ route('admin.refunds.index') }}">Review refunds</a>
            <a href="{{ route('admin.activities.index') }}">Manage activities</a>
            <a href="{{ route('admin.users.index') }}">Manage users</a>
            <a href="{{ route('admin.messages.index') }}">View contact messages</a>
            <a href="{{ route('admin.notifications.index') }}">Notifications</a>
        </nav>
    </section>
</div>
@endsection
