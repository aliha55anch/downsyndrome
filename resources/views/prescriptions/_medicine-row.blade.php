<fieldset class="rx-medicine-row">
    <legend>Medicine</legend>
    <label class="rx-span-2">Name and strength<input name="medicines[{{ $index }}][name]" maxlength="200" value="{{ $medicine['name'] ?? '' }}" placeholder="e.g. Paracetamol syrup 120 mg/5 ml"></label>
    <label>Dose<input name="medicines[{{ $index }}][dosage]" maxlength="200" value="{{ $medicine['dosage'] ?? '' }}" placeholder="e.g. 5 ml"></label>
    <label>Route<input name="medicines[{{ $index }}][route]" maxlength="100" value="{{ $medicine['route'] ?? '' }}" placeholder="e.g. By mouth" list="rx-routes"></label>
    <label>How often<input name="medicines[{{ $index }}][frequency]" maxlength="200" value="{{ $medicine['frequency'] ?? '' }}" placeholder="e.g. Twice daily"></label>
    <label>Duration<input name="medicines[{{ $index }}][duration]" maxlength="200" value="{{ $medicine['duration'] ?? '' }}" placeholder="e.g. 5 days"></label>
    <label class="rx-span-2">Directions for this medicine<input name="medicines[{{ $index }}][instructions]" maxlength="300" value="{{ $medicine['instructions'] ?? '' }}" placeholder="e.g. After food"></label>
    <button type="button" class="btn btn-outline btn-small rx-remove">Remove</button>
</fieldset>
