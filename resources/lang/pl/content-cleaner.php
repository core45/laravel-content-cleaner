<?php

declare(strict_types=1);

return [

    'verification' => [
        'title' => 'Weryfikacja treści',
        'action' => 'Zweryfikuj treść',
        'run' => 'Uruchom weryfikację',
        'never_run' => 'Jeszcze nie zweryfikowano',
        'stale' => 'Treść zmieniła się od ostatniej weryfikacji',
    ],

    'claims' => [
        'marks' => 'Brak niewidocznych znaczników',
        'provenance' => 'Brak metadanych pochodzenia AI',
        'human' => 'Brzmi jak tekst ludzki',
        'cadence' => 'Wyrażenia typowe dla AI',
    ],

    'status' => [
        'pass' => 'Zaliczone',
        'fail' => 'Niezaliczone',
        'unknown' => 'Niesprawdzone',
        'unavailable' => 'Usługa niedostępna',
        'insufficient_text' => 'Za mało tekstu do oceny',
        'locale_not_supported' => 'Nie oceniane dla tego języka',
    ],

    'outcome' => [
        'cleaned' => 'Wyczyszczono',
        'unchanged' => 'Już czyste',
        'skipped' => 'Nie ma czego czyścić',
        'disabled' => 'Czyszczenie wyłączone',
        'failed' => 'Czyszczenie nie powiodło się, treść zapisana bez zmian',
    ],

    'summary' => [
        'removed' => 'Usunięto :count niewidoczny znak|Usunięto :count niewidoczne znaki|Usunięto :count niewidocznych znaków',
        'replaced' => 'Zamieniono :count znak|Zamieniono :count znaki|Zamieniono :count znaków',
        'metadata_dropped' => 'Usunięto :count blok metadanych|Usunięto :count bloki metadanych|Usunięto :count bloków metadanych',
        'markers_found' => 'Znaleziono :count wyrażenie|Znaleziono :count wyrażenia|Znaleziono :count wyrażeń',
    ],

    'notice' => [
        'pixel_watermark' => 'Tylko metadane i dane pochodzenia. Znaki wodne osadzone w pikselach obrazu nie są usuwane.',
        'not_a_certificate' => 'To potwierdza, że narzędzie nie znalazło żadnych znaczników. Nie gwarantuje, że detektor producenta ich nie wykryje.',
        'score_not_comparable' => 'Wynik oceny stylu jest lokalną diagnostyką i nie jest porównywalny z wynikiem wykrywania AI.',
    ],

];
