<?php

// Only the rules customer forms use; anything else falls back to English.
return [
    'required' => ':attribute দিন।',
    'string' => ':attribute লেখা হতে হবে।',
    'integer' => ':attribute সঠিক নয়।',
    'enum' => ':attribute বেছে নিন।',
    'in' => ':attribute সঠিক নয়।',
    'digits' => ':attribute :digits সংখ্যার হতে হবে।',
    'max' => ['string' => ':attribute সর্বোচ্চ :max অক্ষরের হতে পারে।'],
    'min' => ['string' => ':attribute কমপক্ষে :min অক্ষরের হতে হবে।'],
    'password' => ['uncompromised' => 'এই পাসওয়ার্ড সহজে অনুমান করা যায়। অন্য একটি দিন।'],
    'regex' => ':attribute সঠিক নয়।',
    'attributes' => ['code' => 'কোড', 'customer' => 'সংযোগ'],
];
