<?php

return [
    'required' => 'Vul :attribute in.',
    'required_if' => 'Vul :attribute in voor deze keuze.',
    'string' => ':Attribute moet tekst zijn.',
    'integer' => ':Attribute moet een geheel getal zijn.',
    'numeric' => ':Attribute moet een getal zijn.',
    'email' => 'Vul een geldig e-mailadres in voor :attribute.',
    'confirmed' => 'De bevestiging van :attribute komt niet overeen.',
    'unique' => ':Attribute is al in gebruik.',
    'exists' => 'De gekozen :attribute is ongeldig.',
    'in' => 'De gekozen :attribute is ongeldig.',
    'regex' => ':Attribute heeft een ongeldig formaat.',
    'uuid' => ':Attribute moet een geldige UUID zijn.',
    'decimal' => ':Attribute mag maximaal twee decimalen bevatten.',
    'boolean' => 'Kies een geldige waarde voor :attribute.',
    'current_password' => 'Het huidige wachtwoord is onjuist.',
    'min' => ['numeric' => ':Attribute moet minimaal :min zijn.', 'string' => ':Attribute moet minimaal :min tekens bevatten.', 'array' => ':Attribute moet minimaal :min elementen bevatten.'],
    'max' => ['numeric' => ':Attribute mag maximaal :max zijn.', 'string' => ':Attribute mag maximaal :max tekens bevatten.', 'array' => ':Attribute mag maximaal :max elementen bevatten.'],
    'between' => ['numeric' => ':Attribute moet tussen :min en :max liggen.', 'string' => ':Attribute moet tussen :min en :max tekens bevatten.'],
    'password' => ['min' => 'Het wachtwoord moet minimaal :min tekens bevatten.'],
    'attributes' => [
        'name' => 'naam', 'email' => 'e-mailadres', 'password' => 'wachtwoord', 'password_confirmation' => 'wachtwoordbevestiging',
        'sender_name' => 'naam van de verzender', 'sender_email' => 'e-mailadres van de verzender', 'sender_street' => 'straat van de verzender', 'sender_house_number' => 'huisnummer van de verzender', 'sender_postcode' => 'postcode van de verzender', 'sender_city' => 'woonplaats van de verzender',
        'recipient_name' => 'naam van de ontvanger', 'recipient_email' => 'e-mailadres van de ontvanger', 'recipient_street' => 'straat van de ontvanger', 'recipient_house_number' => 'huisnummer van de ontvanger', 'recipient_postcode' => 'postcode van de ontvanger', 'recipient_city' => 'woonplaats van de ontvanger',
        'weight_grams' => 'gewicht', 'length_cm' => 'lengte', 'width_cm' => 'breedte', 'height_cm' => 'hoogte', 'package_type' => 'pakkettype', 'code' => 'code', 'method' => 'invoermethode', 'operation' => 'controlepunt', 'location' => 'locatie', 'details' => 'reden', 'courier_id' => 'chauffeur', 'courier_region_code' => 'rayon', 'account_role' => 'rol',
    ],
];
