@include('bibliotheek.partials.catalog-choice',[
    'name'=>'category','label'=>'Genre','choices'=>\App\Services\LibraryCatalogChoices::genres(),
    'placeholder'=>'Kies een genre','addLabel'=>'Nieuw genre toevoegen','maxLength'=>255,
    'required'=>true,'value'=>$value ?? '', 'fieldClass'=>$fieldClass ?? '',
])
