@php($selectedGenre = (string) old('category', $value ?? ''))
<div class="library-field {{ $fieldClass ?? '' }}">
    <label for="category">Genre</label>
    <select id="category" name="category">
        <option value="">Kies een genre (optioneel)</option>
        @foreach(\App\Services\LibraryCatalogChoices::GENRES as $genre)
            <option value="{{ $genre }}" @selected($selectedGenre === $genre)>{{ $genre }}</option>
        @endforeach
        @if($selectedGenre !== '' && !in_array($selectedGenre,\App\Services\LibraryCatalogChoices::GENRES,true))
            <option value="{{ $selectedGenre }}" selected>{{ $selectedGenre }} (bestaand / opgezocht)</option>
        @endif
    </select>
</div>
