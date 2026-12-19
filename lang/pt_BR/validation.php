<?php

/*
 * Default message of every rule used in app/. A form or request that words its own
 * message in messages() still wins; without an entry here the error is shown in
 * English (tests/Feature/PortugueseValidationTest.php checks it).
 */
return [
    'after' => 'O campo :attribute deve ser uma data depois de :date.',
    'array' => 'O campo :attribute deve ser uma lista.',
    'before' => 'O campo :attribute deve ser uma data antes de :date.',
    'between' => [
        'array' => 'O campo :attribute deve ter de :min a :max itens.',
        'file' => 'O arquivo do campo :attribute deve ter de :min a :max kilobytes.',
        'numeric' => 'O campo :attribute deve estar entre :min e :max.',
        'string' => 'O campo :attribute deve ter de :min a :max caracteres.',
    ],
    'boolean' => 'O campo :attribute deve ser verdadeiro ou falso.',
    'confirmed' => 'A confirmação do campo :attribute não confere.',
    'date' => 'O campo :attribute deve ser uma data válida.',
    'date_format' => 'O campo :attribute deve estar no formato :format.',
    'decimal' => 'O campo :attribute deve ter :decimal casas decimais.',
    'distinct' => 'O campo :attribute tem um valor repetido.',
    'email' => 'O campo :attribute deve ser um e-mail válido.',
    'enum' => 'O valor escolhido para :attribute é inválido.',
    'exists' => 'O valor escolhido para :attribute é inválido.',
    'in' => 'O valor escolhido para :attribute é inválido.',
    'integer' => 'O campo :attribute deve ser um número inteiro.',
    'ip' => 'O campo :attribute deve ser um endereço IP válido.',
    'max' => [
        'array' => 'O campo :attribute pode ter no máximo :max itens.',
        'file' => 'O arquivo do campo :attribute pode ter no máximo :max kilobytes.',
        'numeric' => 'O campo :attribute pode ser no máximo :max.',
        'string' => 'O campo :attribute pode ter no máximo :max caracteres.',
    ],
    'min' => [
        'array' => 'O campo :attribute deve ter pelo menos :min itens.',
        'file' => 'O arquivo do campo :attribute deve ter pelo menos :min kilobytes.',
        'numeric' => 'O campo :attribute deve ser pelo menos :min.',
        'string' => 'O campo :attribute deve ter pelo menos :min caracteres.',
    ],
    'password' => [
        'letters' => 'A :attribute precisa ter pelo menos uma letra.',
        'mixed' => 'A :attribute precisa ter letras maiúsculas e minúsculas.',
        'numbers' => 'A :attribute precisa ter pelo menos um número.',
        'symbols' => 'A :attribute precisa ter pelo menos um símbolo.',
        'uncompromised' => 'Esta :attribute apareceu num vazamento de dados. Escolha outra.',
    ],
    'regex' => 'O formato do campo :attribute é inválido.',
    'required' => 'Informe o campo :attribute.',
    'string' => 'O campo :attribute deve ser um texto.',
    'unique' => 'Já existe um cadastro com este valor no campo :attribute.',

    // Names shown in place of the field keys of the API and the forms.
    'attributes' => [
        'abilities' => 'permissões',
        'abilities.*' => 'permissão',
        'customer_id' => 'cliente',
        'days' => 'validade',
        'discount_cents' => 'desconto',
        'email' => 'e-mail',
        'items' => 'itens',
        'items.*' => 'item',
        'items.*.discount_cents' => 'desconto do item',
        'items.*.id' => 'código do item',
        'items.*.quantity' => 'quantidade',
        'items.*.type' => 'tipo do item',
        'login' => 'e-mail ou usuário',
        'name' => 'nome',
        'notes' => 'observações',
        'password' => 'senha',
        'plate' => 'placa',
        'remember' => 'manter conectado',
        'role' => 'papel',
        'search' => 'busca',
        'status' => 'status',
        'type' => 'tipo',
        'valid_days' => 'validade em dias',
        'vehicle_id' => 'veículo',
    ],
];
