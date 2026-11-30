<?php

// Tekstai – juodraštis, kol jų neperžiūrėjo gimtakalbis (Q-055).

return [

    'brand' => 'ftdsk',

    'nav' => [
        'albums' => 'Albumai',
        'devices' => 'Įrenginiai',
    ],

    'home' => [
        'title' => 'Nuotraukų galerijos fotografams',
        'text' => 'Registracija tik su pakvietimu.',
    ],

    'invite' => [
        'title' => 'Pakvietimas į ftdsk',
        'lead' => 'Paspausk mygtuką, ir šis įrenginys bus prijungtas prie tavo paskyros. Registracijos formos nėra.',
        'button' => 'Pradėti',
        'devices_left' => 'Šią nuorodą dar galima panaudoti įrenginiuose: :count.',
        'computer_hint' => 'Nuotraukas patogiau kelti iš kompiuterio. Tą pačią nuorodą gali atidaryti ir ten.',

        'unusable' => [
            'title' => 'Pakvietimas negalioja',
            'not_found' => 'Tokio pakvietimo nėra. Patikrink, ar nuoroda nukopijuota visa.',
            'expired' => 'Pakvietimo galiojimas baigėsi. Paprašyk naujos nuorodos.',
            'exhausted' => 'Ši nuoroda jau panaudota visuose leidžiamuose įrenginiuose. Atšauk vieną iš jų skiltyje „Įrenginiai“ arba paprašyk naujos nuorodos.',
        ],

        'in_app' => [
            'title' => 'Atidaryk nuorodą naršyklėje',
            'text' => '„Instagram“ ir „Messenger“ atidaro nuorodas savo lange, kuriame prisijungimas neišlieka. Nukopijuok nuorodą ir atidaryk ją „Safari“ arba „Chrome“.',
        ],
    ],

    'auth' => [
        'required' => [
            'title' => 'Reikia prisijungti',
            'text' => 'Šis įrenginys neprijungtas prie paskyros. Atidaryk savo pakvietimo nuorodą.',
        ],
    ],

    // Albumo būsenos: tie patys žodžiai visur (D-123).
    'status' => [
        'uploading' => 'Keliama',
        'processing' => 'Apdorojama',
        'ready' => 'Paruošta',
        'two_copies' => 'Dvi kopijos',
    ],

    'albums' => [
        'title' => 'Albumai',
        'empty' => 'Albumų dar nėra.',
        'new' => 'Naujas albumas',
        'untitled' => 'Albumas :date',
        'usage' => 'Užimta :used iš :limit.',
        'usage_unlimited' => 'Užimta :used. Vietos limito nėra.',
        'published' => 'Paskelbta',
        // Juodraštis (Q-055): be daugiskaitos formų, kad nereikėtų linksniuoti.
        'problems' => 'Neapdorotų nuotraukų: :count',
        'column' => [
            'cover' => 'Viršelis',
            'title' => 'Pavadinimas',
            'date' => 'Data',
            'photos' => 'Nuotraukos',
            'status' => 'Būsena',
        ],
    ],

    // Fotografo adreso dalis (ftd.sk/{slug}/…): rodoma tik komandos „ftdsk:invite“ klaidose.
    'slug' => [
        'length' => 'Adreso dalis turi būti nuo :min iki :max ženklų.',
        'format' => 'Adreso dalyje gali būti tik mažosios lotyniškos raidės, skaitmenys ir brūkšneliai tarp jų.',
        'reserved' => 'Šis žodis rezervuotas sistemai.',
        'taken' => 'Tokia adreso dalis jau užimta.',
        'missing' => 'Nenurodytas --slug: be adreso dalies ši paskyra negalės skelbti galerijų.',
    ],

    'email' => [
        'label' => 'El. paštas',
        'hint' => 'Galerijos bus paskelbtos, kai nurodysi el. paštą. Jo prireiks prisijungimui kitame įrenginyje.',
        'save' => 'Išsaugoti',
        'invalid' => 'Įvesk tinkamą el. pašto adresą.',
        'taken' => 'Šis el. paštas jau naudojamas.',
    ],

    'upload' => [
        'title' => 'Naujas albumas',
        'drop' => 'Nutempk čia aplanką su nuotraukomis',
        'drop_more' => 'Nori pridėti ar pakeisti nuotraukų? Nutempk aplanką dar kartą – bus įkelti tik nauji ir pakeisti failai.',
        'hint' => 'Tinka JPG, HEIC, PNG ir TIFF failai iki :mb MB.',
        'pick' => 'Pasirinkti aplanką',
        'pick_files' => 'Pasirinkti failus',
        'meter' => 'Įkėlimo eiga',
        'count' => ':done iš :total',
        'checking' => 'Tikrinama, ką reikia įkelti…',
        'keep_open' => 'Neuždaryk šio lango, kol įkėlimas baigsis. Nutrūkus ryšiui, įkėlimas tęsis nuo tos pačios vietos.',
        'done' => 'Visos nuotraukos įkeltos.',
        'nothing_new' => 'Naujų ar pakeistų failų nėra – viskas jau įkelta.',
        'offline' => 'Nėra interneto ryšio. Įkėlimas tęsis pats, kai ryšys atsiras.',
        'resume' => 'Įkėlimas nebaigtas. Nutempk tą patį aplanką dar kartą – bus įkelti tik trūkstami failai.',
        'problems' => 'Failai, kurių įkelti nepavyko',
        'reason' => [
            'type' => 'netinkamas failo tipas',
            'size' => 'failas didesnis nei :mb MB',
            'empty' => 'tuščias failas',
            'failed' => 'įkelti nepavyko, nutempk failą dar kartą',
            'retrying' => 'nepavyksta įkelti, bandoma dar kartą',
            'quota' => 'netelpa į paskyros limitą',
        ],
        'quota' => 'Nuotraukos netelpa į paskyros limitą (:limit). Užimta :used, bandoma įkelti :requested.',
        'too_many' => 'Aplanke per daug failų: daugiausia :max.',
        'server_down' => 'Serveris neatsako. Bandoma dar kartą – skirtuko neuždaryk.',
        'error' => 'Įvyko klaida. Perkrauk puslapį ir pabandyk dar kartą.',
    ],

    'gallery' => [
        'empty' => 'Šioje galerijoje nuotraukų dar nėra.',
        'count' => ':count nuotrauka|:count nuotraukos|:count nuotraukų',
        'photo' => 'Nuotrauka :number',
        'by' => 'Fotografas: :name',
        'position' => ':number / :count',
        'back' => '← Visos nuotraukos',
        'previous' => '← Ankstesnė',
        'next' => 'Kita →',
        'neighbours' => 'Kitos nuotraukos',
        'save' => 'Išsaugoti nuotrauką',
        'saving' => 'Ruošiama…',
        'save_ready' => 'Paruošta. Bakstelėk dar kartą',
        'locked' => [
            'lead' => 'Galerija apsaugota slaptažodžiu. Jį žino fotografas.',
            'label' => 'Slaptažodis',
            'submit' => 'Atidaryti',
            'wrong' => 'Slaptažodis neteisingas.',
            'too_many' => 'Per daug bandymų. Bandyk dar kartą po :minutes min.',
        ],
        'closed' => 'Galerija uždaryta: fotografas jos dabar nerodo.',
    ],

    'devices' => [
        'title' => 'Įrenginiai',
        'lead' => 'Įrenginiai, prijungti prie tavo paskyros.',
        'current' => 'šis įrenginys',
        'unknown' => 'Nežinomas įrenginys',
        'last_seen' => 'Paskutinį kartą matytas :when',
        'revoke' => 'Atšaukti',
    ],

];
