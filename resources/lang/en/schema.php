<?php

declare(strict_types=1);

return [
    'bad_json' => 'The file is not valid JSON. A missing or extra comma is a common cause. (:reason)',
    'not_an_object' => ':at: this has to be an object, in curly brackets.',
    'not_a_list' => ':at: this has to be a list, in square brackets.',
    'not_a_string' => ':at: this has to be a text, in quotation marks.',
    'not_a_boolean' => ':at: it can only be true or false, without quotation marks.',
    'not_a_number' => ':at: it can only be a number, without quotation marks.',
    'not_allowed' => ':at: this value is not allowed. Possible values: :allowed.',
    'missing' => ':at: missing or empty.',
    'unknown_setting' => ':at: unknown setting. Check it for typing errors.',
    'bad_key' => ':at: it has to start with a lowercase letter and may only contain lowercase letters without accents, digits, hyphens and underscores (at most 40 characters).',
    'key_is_not_file_name' => 'The value of key (“:key”) has to be the same as the name of the file (:file).',
    'bad_prefix' => ':at: it has to start with a slash and may only contain lowercase letters without accents, digits and hyphens, for example /projects.',
    'bad_field_key' => ':at: it has to start with a lowercase letter and may only contain lowercase letters without accents, digits and underscores.',
    'duplicate_field' => ':at: there is already a field with this key on this level.',
    'long_field_key' => ':at: the key can be at most :max characters together with those of its parent fields.',
    'unknown_field_type' => ':at: unknown field type: “:type”. Possible values: :known.',
    'no_sub_fields' => ':at: at least one sub-field is needed.',
    'unexpected_sub_fields' => ':at: the type “:type” cannot have sub-fields.',
    'not_indexable' => ':at: the type “:type” cannot be indexed.',
    'indexed_in_repeater' => ':at: there can be no indexed field inside a repeater.',
    'mixed_repeater' => ':at: the permission cannot differ inside a repeater. Set it on the repeater.',
    'bad_options' => ':at: at least one option is needed, in the form "key": "Label".',
    'no_relation_target' => ':at: list the content types that can be linked, for example ["page"].',
    'no_taxonomy' => ':at: give the key of the taxonomy.',
    'unknown_taxonomy' => 'taxonomies: there is no such taxonomy (or it is faulty): “:key”.',
    'unknown_relation_target' => ':at: there is no such content type (or it is faulty): “:key”.',
    'unknown_terms_target' => ':at: there is no such taxonomy (or it is faulty): “:key”.',
    'taxonomy_twice' => ':at: the taxonomy “:key” is also in the taxonomies list of the type. Keep it in one of the two places only.',
];
