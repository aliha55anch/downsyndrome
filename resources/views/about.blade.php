@extends('layouts.public')

@section('title', 'About Little Steps')
@section('body_class', 'care-page about-page')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/care.css') }}">
@endpush

@section('content')
@include('partials.site-hero', [
    'eyebrow' => 'About Little Steps',
    'title' => 'Support for your child’s',
    'accent' => 'next step.',
    'lead' => 'Little Steps brings practical learning activities, clear information, and professional support together in one welcoming place for families.',
    'image' => 'area-learning.jpeg',
    'imageAlt' => 'A child enjoying a book outdoors',
    'actions' => [
        ['Explore activities', route('activities.index'), 'primary'],
        ['Find a professional', route('doctors.index'), 'ghost'],
    ],
])

<section class="care-body about-intro">
    <div class="container">
        <div class="about-section-heading"><span class="care-kicker">Our purpose</span><h2>A welcoming place to learn, connect, and find support.</h2><p>Every child is an individual with their own interests, strengths, and pace. Little Steps helps families find practical ways to encourage learning and connect with support.</p></div>
        <div class="about-pillars">
            <article class="about-pillar"><span class="about-pillar__number">01</span><h3>Explore activities</h3><p>Find simple activities for communication, movement, daily routines, and play.</p><a href="{{ route('activities.index') }}">Browse activities <span aria-hidden="true">→</span></a></article>
            <article class="about-pillar"><span class="about-pillar__number">02</span><h3>Track small steps</h3><p>Save activities and keep a family-friendly view of learning progress over time.</p><a href="{{ route('register') }}">Create a family account <span aria-hidden="true">→</span></a></article>
            <article class="about-pillar"><span class="about-pillar__number">03</span><h3>Find professional support</h3><p>Browse verified professionals and choose support that fits your family.</p><a href="{{ route('doctors.index') }}">Explore consultancy <span aria-hidden="true">→</span></a></article>
        </div>
    </div>
</section>

<section class="about-understanding">
    <div class="container about-understanding__grid">
        <div><span class="care-kicker">Clear information</span><h2>About Down syndrome</h2><p>Down syndrome is a genetic condition caused by an extra copy of chromosome 21. It can affect how a person develops, but every person is different. Children learn and grow in their own ways and may benefit from tailored support.</p><p>The extra chromosome happens by chance. It is nobody&rsquo;s fault and is not caused by anything a parent did or did not do.</p><div class="about-medical-note"><strong>For health questions</strong><span>This page offers general information, not medical advice. A qualified health professional can give guidance for your child.</span></div></div>
        <div class="about-facts-card"><h3>Every child is an individual</h3><ul><li>Children have their own personalities, interests, and strengths.</li><li>Some may need extra time, practice, or different ways to learn.</li><li>Families can ask professionals about health checks and support.</li><li>Play, everyday routines, and connection can all create opportunities to learn.</li></ul></div>
    </div>
</section>

<section class="care-body about-myths">
    <div class="container">
        <div class="about-section-heading"><span class="care-kicker">Facts &amp; understanding</span><h2>Common questions, clear answers</h2><p>There is no single way to experience Down syndrome. These short answers are a starting point for learning more.</p></div>
        <div class="about-faq-list">
            <details><summary>Can children with Down syndrome learn new things?</summary><p>Yes. Children can learn throughout life. Some may benefit from more time, repetition, and support that suits their needs.</p></details>
            <details><summary>Are all children with Down syndrome the same?</summary><p>No. Each child has their own personality, abilities, interests, and pace of development.</p></details>
            <details><summary>Does Down syndrome always mean a child is unwell?</summary><p>No. Some health conditions are more common, so families can ask their child&rsquo;s doctor about recommended checkups and care.</p></details>
            <details><summary>Can children attend inclusive schools?</summary><p>Many children attend inclusive schools. The right setting and supports depend on each child and family.</p></details>
        </div>
    </div>
</section>

<section class="about-next-step"><div class="container"><div class="about-next-step__card"><div><span class="care-kicker">A next step for your family</span><h2>Start with what feels helpful today.</h2><p>Explore an activity, look for professional support, or send our team a question.</p></div><div class="care-hero__actions"><a class="care-btn care-btn--primary" href="{{ route('activities.index') }}">Find activities</a><a class="care-btn care-btn--outline" href="{{ route('contact.create') }}">Contact us</a></div></div></div></section>
@endsection
