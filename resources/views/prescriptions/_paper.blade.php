{{-- The prescription itself, as printed. Expects: $appointment, $prescription --}}
@php
    $doctor = $appointment->doctorProfile;
    $credentials = collect([$doctor->qualification, $doctor->specialty])->filter()->implode(' · ');
@endphp
<article class="rx-paper" aria-label="Prescription">
    <header class="rx-head">
        <div>
            <h2>{{ $doctor->professional_title }} {{ $doctor->user->name }}</h2>
            @if($credentials)<p>{{ $credentials }}</p>@endif
            @if($doctor->license_number)<p>Registration no. {{ $doctor->license_number }}@if($doctor->issuing_authority) · {{ $doctor->issuing_authority }}@endif</p>@endif
        </div>
        <div class="rx-head__clinic">
            <strong>{{ $doctor->workplace ?: config('app.name') }}</strong>
            @if($doctor->workplace_address)<p>{{ $doctor->workplace_address }}</p>@endif
            @if($doctor->city)<p>{{ $doctor->city }}</p>@endif
            @if($doctor->phone)<p>Phone {{ $doctor->phone }}</p>@endif
        </div>
    </header>

    <dl class="rx-patient">
        <div><dt>Patient</dt><dd>{{ $prescription->patient_name ?: $appointment->patient->name }}</dd></div>
        <div><dt>Age</dt><dd>{{ $prescription->patient_age ?: 'Not recorded' }}</dd></div>
        <div><dt>Sex</dt><dd>{{ $prescription->patient_sex ?: 'Not recorded' }}</dd></div>
        <div><dt>Weight</dt><dd>{{ $prescription->patient_weight ?: 'Not recorded' }}</dd></div>
        <div><dt>Date</dt><dd>{{ $prescription->published_at?->setTimezone($appointment->timezone)->format('d M Y') ?? 'Draft, not issued' }}</dd></div>
        <div><dt>Reference</dt><dd>LS-APT-{{ $appointment->id }}</dd></div>
        <div><dt>Account holder</dt><dd>{{ $appointment->patient->name }}</dd></div>
        <div><dt>Consultation</dt><dd>{{ $appointment->localStartsAt()->format('d M Y, g:i A') }} · {{ $appointment->consultation_type === 'online' ? 'Online' : 'In person' }}</dd></div>
    </dl>

    <p class="rx-allergies"><strong>Allergies:</strong> <span>{{ $prescription->allergies ?: 'None recorded' }}</span></p>

    <div class="rx-clinical">
        <section><h3>Presenting complaints</h3><p>{{ $prescription->symptoms ?: 'Not recorded' }}</p></section>
        <section><h3>Diagnosis</h3><p>{{ $prescription->diagnosis ?: 'Not recorded' }}</p></section>
    </div>

    <section class="rx-medicines">
        <p class="rx-symbol" aria-hidden="true">&#8478;</p>
        <h3 class="visually-hidden">Medicines</h3>
        @if(empty($prescription->medicines))
            <p>No medicines prescribed.</p>
        @else
            <div class="rx-table-wrap">
                <table class="rx-table">
                    <thead><tr><th scope="col">#</th><th scope="col">Medicine</th><th scope="col">Dose</th><th scope="col">Route</th><th scope="col">How often</th><th scope="col">For</th></tr></thead>
                    <tbody>
                        @foreach($prescription->medicines as $medicine)
                            <tr>
                                <td data-label="#">{{ $loop->iteration }}</td>
                                <td data-label="Medicine"><strong>{{ $medicine['name'] ?? '' }}</strong>@if(!empty($medicine['instructions']))<small>{{ $medicine['instructions'] }}</small>@endif</td>
                                <td data-label="Dose">{{ $medicine['dosage'] ?? '' }}</td>
                                <td data-label="Route">{{ $medicine['route'] ?? '' ?: '—' }}</td>
                                <td data-label="How often">{{ $medicine['frequency'] ?? '' }}</td>
                                <td data-label="For">{{ $medicine['duration'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @foreach(['Tests and investigations' => $prescription->investigations, 'Advice and instructions' => $prescription->instructions, 'Additional notes' => $prescription->notes, 'Follow-up' => $prescription->follow_up] as $heading => $text)
        @if(filled($text))<section class="rx-section"><h3>{{ $heading }}</h3><p>{{ $text }}</p></section>@endif
    @endforeach

    <footer class="rx-foot">
        <p>Issued electronically through {{ config('app.name') }} after consultation LS-APT-{{ $appointment->id }}. Contact the prescriber before changing or stopping any medicine.</p>
        <div class="rx-signature">
            <strong>{{ $doctor->professional_title }} {{ $doctor->user->name }}</strong>
            <span>{{ $prescription->published_at ? 'Issued electronically '.$prescription->published_at->setTimezone($appointment->timezone)->format('d M Y, g:i A') : 'Not yet issued' }}</span>
        </div>
    </footer>
</article>
