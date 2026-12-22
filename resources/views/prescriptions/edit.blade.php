@extends('layouts.doctor')
@section('title', 'Prescription draft')
@section('heading', 'Digital prescription')
@section('doctor-content')
<section class="doctor-panel rx-editor">
    <p><strong>{{ $appointment->patient->name }}</strong> · {{ $appointment->localStartsAt()->format('D, M j, Y · g:i A') }} · LS-APT-{{ $appointment->id }}</p>
    <p class="muted">Drafts are private to you. Publishing makes this prescription available only to the patient, treating doctor, and authorized administrators. A published prescription cannot be edited.</p>
    <form method="POST" action="{{ route('doctor.appointments.prescription.save', $appointment) }}" data-autosave id="prescription-form">@csrf
        <h2>Patient details</h2>
        <div class="rx-grid">
            <div class="rx-span-2"><label for="patient_name">Patient name</label><input id="patient_name" name="patient_name" maxlength="150" value="{{ old('patient_name', $prescription->patient_name) }}" placeholder="Child or adult who was seen"></div>
            <div><label for="patient_age">Age</label><input id="patient_age" name="patient_age" maxlength="40" value="{{ old('patient_age', $prescription->patient_age) }}" placeholder="e.g. 4 years"></div>
            <div><label for="patient_sex">Sex</label><select id="patient_sex" name="patient_sex"><option value="">Not recorded</option>@foreach(['Female', 'Male', 'Other'] as $sex)<option value="{{ $sex }}" @selected(old('patient_sex', $prescription->patient_sex) === $sex)>{{ $sex }}</option>@endforeach</select></div>
            <div><label for="patient_weight">Weight</label><input id="patient_weight" name="patient_weight" maxlength="40" value="{{ old('patient_weight', $prescription->patient_weight) }}" placeholder="e.g. 14 kg"></div>
            <div class="rx-span-all"><label for="allergies">Allergies</label><input id="allergies" name="allergies" maxlength="1000" value="{{ old('allergies', $prescription->allergies) }}" placeholder="Write “None known” if asked and none reported"></div>
        </div>

        <h2>Clinical findings</h2>
        <label for="symptoms">Presenting complaints</label><textarea id="symptoms" name="symptoms" maxlength="5000">{{ old('symptoms', $prescription->symptoms) }}</textarea>
        <label for="diagnosis">Diagnosis</label><textarea id="diagnosis" name="diagnosis" maxlength="5000">{{ old('diagnosis', $prescription->diagnosis) }}</textarea>

        <h2>&#8478; Medicines</h2>
        <datalist id="rx-routes"><option value="By mouth"><option value="On the skin"><option value="Inhaled"><option value="Eye drops"><option value="Ear drops"><option value="Nasal"></datalist>
        <div id="medicine-list">
            @foreach(array_values(old('medicines', $prescription->medicines ?? [])) as $index => $medicine)
                @include('prescriptions._medicine-row')
            @endforeach
        </div>
        <template id="medicine-template">@include('prescriptions._medicine-row', ['index' => '__INDEX__', 'medicine' => []])</template>
        <button type="button" class="btn btn-outline btn-small" id="add-medicine">+ Add medicine</button>

        <h2>Plan</h2>
        <label for="investigations">Tests and investigations</label><textarea id="investigations" name="investigations" maxlength="5000">{{ old('investigations', $prescription->investigations) }}</textarea>
        <label for="instructions">Advice and instructions</label><textarea id="instructions" name="instructions" maxlength="5000">{{ old('instructions', $prescription->instructions) }}</textarea>
        <label for="notes">Additional notes</label><textarea id="notes" name="notes" maxlength="5000">{{ old('notes', $prescription->notes) }}</textarea>
        <label for="follow_up">Follow-up</label><textarea id="follow_up" name="follow_up" maxlength="2000">{{ old('follow_up', $prescription->follow_up) }}</textarea>
        <div class="btn-row"><button class="btn btn-outline" type="submit">Save draft</button><button class="btn btn-blue" type="submit" formaction="{{ route('doctor.appointments.prescription.publish', $appointment) }}" formmethod="POST" onclick="return confirm('Publish this prescription to the patient? It cannot be edited afterwards.')">Publish prescription</button></div>
    </form>
</section>
<script>
(() => {
    const list = document.getElementById('medicine-list');
    const template = document.getElementById('medicine-template');
    let next = list.querySelectorAll('.rx-medicine-row').length;
    const addRow = () => { list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', next++)); };
    document.getElementById('add-medicine').addEventListener('click', addRow);
    list.addEventListener('click', (event) => { if (event.target.closest('.rx-remove')) event.target.closest('.rx-medicine-row').remove(); });
    if (!next) addRow();
})();
</script>
@endsection
