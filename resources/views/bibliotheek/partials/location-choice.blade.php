<div class="library-field">
    <label for="shelf_location">Rek / locatie</label>
    <input id="shelf_location" name="shelf_location" list="library-shelf-locations" value="{{ old('shelf_location', $value ?? '') }}" maxlength="120" placeholder="Kies of typ een nieuwe locatie" autocomplete="off">
    <datalist id="library-shelf-locations">
        @foreach(\App\Services\LibraryCatalogChoices::locations() as $location)
            <option value="{{ $location }}"></option>
        @endforeach
    </datalist>
    <p class="library-help">Kies een locatie uit de lijst of typ een nieuwe. Na registratie van het exemplaar verschijnt die ook in de keuzelijst.</p>
</div>
