<?php

return [
    'name_required' => 'Give the theme a name (up to 120 characters).',
    'look_unknown' => 'The look chosen for ":point" is not offered by any feature that is on.',
    'cannot_delete_active' => 'This theme is the one the app is wearing. Make another theme active first.',
    'image_invalid' => 'This picture slot or look is not offered.',
    'header_file' => 'Header file',
    'header_file_help' => 'The file the top of every page is drawn with, made by your designer: a Lottie animation (.json), an animated WebP, or a picture (png, jpg, webp, svg). It goes with the theme.',
    'navbar_file' => 'Bottom bar file',
    'navbar_file_help' => 'The file the bottom bar is drawn behind, made by your designer: a picture (png, jpg, webp, svg), an animated WebP or a Lottie animation (.json). It is drawn to the bottom edge of the screen, under the system buttons of the phone. Without one, the bar keeps its colour. It goes with the theme.',
    'header_file_lottie' => 'Lottie animation',
    'header_lottie_invalid' => 'This Lottie file is not valid or too big (up to 300 KB, 20 seconds, 60 frames per second).',
    'header_lottie_forbidden' => 'This Lottie file has expressions, effects, pictures, text or fonts. Export it as shapes and gradients only.',
    'header_svg_animated' => 'This SVG is animated and the app cannot play an animated SVG yet. Send a Lottie (.json) or an animated WebP instead, or a still SVG.',
    'header_svg_unsafe' => 'This SVG has a script, a link to the outside or something the app does not accept. Export a plain SVG.',
];
