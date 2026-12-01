@include('bibliotheek.partials.catalog-choice',[
    'name'=>'shelf_location','label'=>'Rek / locatie','choices'=>\App\Services\LibraryCatalogChoices::locations(),
    'placeholder'=>'Kies een locatie (optioneel)','addLabel'=>'Nieuwe locatie toevoegen','maxLength'=>120,
    'required'=>false,'value'=>$value ?? '',
])
