<?php

declare(strict_types=1);

return [
    'inn' => 'The :attribute field must be a valid INN.',
    'inn_legal_entity' => 'The :attribute field must be a valid INN of an organisation (10 digits).',
    'inn_individual' => 'The :attribute field must be a valid INN of an individual (12 digits).',
    'kpp' => 'The :attribute field must be a valid KPP.',
    'ogrn' => 'The :attribute field must be a valid OGRN.',
    'ogrnip' => 'The :attribute field must be a valid OGRNIP.',
    'snils' => 'The :attribute field must be a valid SNILS.',
    'bik' => 'The :attribute field must be a valid BIK.',
    'bik_exists' => 'The :attribute field must be a BIK from the Bank of Russia directory.',
    'bik_active' => 'The :attribute field must be the BIK of an operating bank.',
    'bank_account' => 'The :attribute field must be a valid account number for the given BIK.',
];
