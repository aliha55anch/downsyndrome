{{-- One list with every document. While applying, this is the last step, so it ends with the Submit button. --}}
<section class="doctor-panel" id="documents" aria-labelledby="documents-title">
    <div class="panel-heading"><div><h2 id="documents-title">Verification documents</h2><p class="muted">PDF, JPG or PNG, up to 10 MB each. Only you and the review team can see them.</p></div></div>

    <form class="document-form" method="POST" action="{{ route($applying ? 'doctor.application.submit' : 'doctor.documents.store') }}" enctype="multipart/form-data"
        @if($applying && ! $profileComplete) data-blocked-title="Complete your profile first" data-blocked-items='@json($missingProfile)' data-blocked-text="Your application cannot be submitted until these profile details are filled in. Files you choose here are kept when you use “Save documents only”." data-blocked-href="{{ route('doctor.profile.edit') }}" data-blocked-action="Complete profile" @endif
        @if(in_array($state, ['approved', 'under_review'], true)) onsubmit="return confirm('Replacing a document sends your profile back for review, and families cannot find it until it is approved again. Continue?')" @endif>
        @csrf
        <ul class="document-list">
            @foreach(\App\Models\DoctorProfile::DOCUMENT_LABELS as $type => $label)
                @php
                    $document = $documents->get($type);
                    $required = array_key_exists($type, \App\Models\DoctorProfile::REQUIRED_DOCUMENTS);
                    $needsFile = $required && (! $document || $document->status === 'rejected');
                @endphp
                <li class="document-item {{ $document ? 'is-'.$document->status : '' }}">
                    <div class="document-item__info">
                        <strong>{{ $label }}</strong> <span class="document-tag {{ $required ? 'is-required' : '' }}">{{ $required ? 'Required' : 'Optional' }}</span>
                        @if($document)
                            <p>{{ $document->original_name }} · uploaded {{ $document->created_at->format('M j, Y') }} · <a href="{{ route('doctor.documents.download', $document) }}">Download</a></p>
                            @if($document->rejection_reason)<p class="field-error">Replacement needed: {{ $document->rejection_reason }}</p>@endif
                        @else
                            <p>{{ $documentHelp[$type] }}</p>
                        @endif
                        @error('documents.'.$type)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <span class="doctor-status status-{{ $document->status ?? 'missing' }}">{{ match($document?->status) { null => $required ? 'Missing' : 'Not added', 'pending' => $applying ? 'Uploaded' : 'Waiting for review', 'rejected' => 'Replace', default => ucfirst($document->status) } }}</span>
                    <div class="document-item__file">
                        <label for="document-{{ $type }}">{{ $document ? 'Replace file' : 'Choose file' }}<span class="visually-hidden"> for {{ $label }}</span></label>
                        <input id="document-{{ $type }}" type="file" name="documents[{{ $type }}]" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" data-max-mb="10" data-label="{{ $label }}" @required($applying && $needsFile)>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="document-actions">
            @if($applying)
                <button class="btn btn-outline" type="submit" formaction="{{ route('doctor.documents.store') }}" formnovalidate data-skip-block>Save documents only</button>
                <button class="btn btn-blue" type="submit">{{ $state === 'rejected' ? 'Resubmit application' : 'Submit application for review' }}</button>
            @else
                <button class="btn btn-blue" type="submit">Upload chosen files</button>
            @endif
        </div>
    </form>
</section>
