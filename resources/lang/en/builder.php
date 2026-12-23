<?php

declare(strict_types=1);

return [
    'errors' => [
        'bad_template' => 'This template is not for this content type, or it has been deleted meanwhile. Reload the page.',
        'no_poster' => 'The service gave no image for this video.',
        'too_many' => 'A page can have at most :max elements.',
        'too_deep' => 'Elements can be nested at most :max levels deep.',
        'bad_id' => 'The structure of the page is damaged (a wrong or repeated ID). Reload the page.',
        'unknown_type' => 'Unknown element type: :type.',
        'too_long' => '“:element”: the text is too long.',
        'bad_style' => '“:element”: this value of :property cannot be used: :value',
        'bad_css_id' => '“:element”: the CSS ID has to start with a letter and may only contain letters, digits, hyphens and underscores.',
        'bad_attribute' => '“:element”: the attribute “:name” cannot be set (event handlers and the attributes of the system are not allowed).',
        'bad_css' => '“:element”: the custom CSS loads an outside file or contains something not allowed. Images can only come from the media library (/media/…).',
    ],
    'open' => 'Builder',
    'open_help' => 'The layout of the page from elements, with styles.',
    'design' => [
        'saved' => 'The design system was saved.',
        'class_saved' => 'The class was saved.',
        'class_deleted' => 'The class was deleted. It leaves the elements at their next save.',
        'imported' => 'The design system was loaded. Upload the font files again and choose them.',
        'bad_import' => 'This is not a design file exported from Straqe.',
        'bad_key' => 'The name “:key” cannot be used: it has to start with a lowercase letter and may only contain lowercase letters, digits and hyphens. A name can only be used once.',
        'bad_color' => '“:key”: :value is not a colour.',
        'bad_variable' => '“:key”: the value :value cannot be used.',
        'bad_font' => 'The font “:key” is wrong: the family name may only contain letters, digits, spaces and hyphens.',
        'bad_class' => 'The class name “:name” cannot be used: it has to start with a lowercase letter and may only contain lowercase letters, digits and hyphens.',
        'class_taken' => 'There is already a class called “:name”.',
    ],
    'site_elements' => [
        'problem' => 'The custom element “:key” cannot be used: :problem',
        'bad_key' => 'the name of the folder may only contain lowercase letters, digits and hyphens (2–40 characters).',
        'taken' => 'there is already a built-in element with this name.',
        'missing_files' => 'component.json or template.liquid is missing.',
        'bad_json' => 'component.json is faulty or has no “label”.',
        'reserved' => 'the “:name” key of component.json is given by the system, it cannot be set.',
        'bad_tags' => '“tags” can only be a list of HTML tags.',
        'bad_setting' => 'the setting “:key” is faulty (its key, type or options).',
        'bad_template' => 'template.liquid is faulty: :error',
    ],
    'breadcrumbs' => [
        'sample_parent' => 'Parent page',
        'sample_page' => 'Title of the page',
    ],
    'dynamic' => [
        'title' => 'Title',
        'url' => 'Web address',
        'published_at' => 'Date of publishing',
        'author' => 'Author',
        'excerpt' => 'Excerpt (the beginning of the text)',
        'list_title' => 'Title of the list (e.g. Projects, or the name of the category)',
        'description' => 'Description (of the category or tag)',
    ],
];
