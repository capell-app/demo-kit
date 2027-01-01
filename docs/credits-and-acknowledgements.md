# Demo Kit Credits And Acknowledgements

Demo Kit is part of the Capell package set. This page names the main frameworks, packages, authors, and services this package leans on, with a short note about what they make possible here. It is intentionally shorter than the repository-wide credits page and closer to the package itself.

Package role: Demo content and media kit for Capell

## Shared Foundations

- [Laravel](https://laravel.com), created by [Taylor Otwell](https://github.com/taylorotwell), gives this package routing, service providers, Eloquent, validation, queues, events, auth, caching, and the normal Laravel testing surface.
- [Filament](https://filamentphp.com) and the [Filament project](https://github.com/filamentphp/filament) give this package admin resources, pages, widgets, forms, tables, actions, and panel integration.
- [Blade](https://laravel.com/docs/blade) keeps package views close to Laravel, easy to override, and friendly to theme packages.
- [Tailwind CSS](https://tailwindcss.com), by [Tailwind Labs](https://tailwindcss.com), gives package themes and frontend views a shared styling language.
- [Vite](https://vite.dev), by [Evan You](https://github.com/yyx990803) and the Vite team, keeps package asset builds fast and predictable.
- [Composer](https://getcomposer.org), [Packagist](https://packagist.org), and [GitHub](https://github.com) make the package install, split, and release workflow possible. Composer and Packagist deserve a special nod because Capell packages live and update through Composer metadata.
- [Pest](https://pestphp.com), [Orchestra Testbench](https://packages.tools/testbench), [PHPStan](https://phpstan.org), [Larastan](https://github.com/larastan/larastan), [Laravel Pint](https://laravel.com/docs/pint), and [Rector](https://getrector.com) keep this package easier to test, review, and update when bugs are fixed.

## Capell Packages Used Here

- [Capell Admin](https://docs.capell.app) supplies the Capell-side contracts, surfaces, or runtime that Demo Kit builds on.
- [Capell Core](https://docs.capell.app) supplies the Capell-side contracts, surfaces, or runtime that Demo Kit builds on.
- [Capell Frontend](https://docs.capell.app) supplies the Capell-side contracts, surfaces, or runtime that Demo Kit builds on.

## What We Especially Appreciate

Demo Kit is useful because empty installs are hard to judge. Demo content, media, and seedable examples make package bugs easier to reproduce and the product easier to understand.

The three photographs on the demo's home page, and on its Desks, Meeting Rooms and About Us pages, come from Wikimedia Commons, and their makers gave them to the public domain (CC0 1.0). They are kept in the package, so the demo asks no other site for them:

- [White chairs round a wooden table by a window](https://commons.wikimedia.org/wiki/File:Chairs_in_a_meeting_room_%28Unsplash%29.jpg), by Breather.
- [A person writing on loose papers at a wooden table beside a mug](https://commons.wikimedia.org/wiki/File:Person_writing_on_brown_wooden_table_near_white_ceramic_mug.jpg), by Unseen Studio.
- [A bright room with bookshelves, a blue sofa and armchairs](https://commons.wikimedia.org/wiki/File:Bookshelf_and_blue_couch_%28Unsplash%29.jpg), by Ben Garratt.

The photographs of animals and of a desk that the demo's pages and sections use come from Wikimedia Commons as well. Each is CC0 1.0 or in the public domain, and all are cropped and made smaller:

- [A flock of knots in flight against a blue sky with pale clouds](https://commons.wikimedia.org/wiki/File:Flock_of_red_knots_flying_around.jpg), by Pseudopanax (Public domain).
- [Two cats curled up together in a wicker basket](https://commons.wikimedia.org/wiki/File:Maxi_y_Lucilla.jpg), by Epona (Public domain).
- [A fallow deer resting in the shade between tall trees](https://commons.wikimedia.org/wiki/File:Awoken_Deer_%28Unsplash%29.jpg), by Max Smith (CC0 1.0).
- [Two wolfdogs lying on a rock beside the sea](https://commons.wikimedia.org/wiki/File:Czechoslovakian_Wolfdog_pair.jpg), by Margo Peron (Public domain).
- [A bald eagle flying across a clear blue sky](https://commons.wikimedia.org/wiki/File:Bald_eagle_in_flight_%2851080613667%29.jpg), by Lisa Hupp, U.S. Fish and Wildlife Service (Public domain).
- [A peregrine falcon flying below broken cloud](https://commons.wikimedia.org/wiki/File:Peregrine_Falcon_-_Falco_peregrinus_%2851360833707%29.jpg), by Glacier National Park, National Park Service (Public domain).
- [A shoal of fish seen from above in clear, shallow water](https://commons.wikimedia.org/wiki/File:Fish_school_%28Unsplash%29.jpg), by Milada Vigerova (CC0 1.0).
- [Orange, white and black koi carp gathered at the surface of a pond](https://commons.wikimedia.org/wiki/File:Koi_in_a_fish_pond_-_Frank_Green_2015_%28Unsplash%29.jpg), by Frank Green (CC0 1.0).
- [A hedgehog walking over fallen leaves and twigs](https://commons.wikimedia.org/wiki/File:Erinaceus_europaeus5.JPG), by Paulu (CC0 1.0).
- [An elephant and its calf walking among low bushes](https://commons.wikimedia.org/wiki/File:Elephants-1210045_960_720.jpg), by Cristy Zinn (CC0 1.0).
- [A burrowing owl perched on a thistle in a dry meadow](https://commons.wikimedia.org/wiki/File:Burrowing_Owl_%2850131622122%29.jpg), by Dustin Casady, U.S. Fish and Wildlife Service (Public domain).
- [A desk with a laptop, a lamp and stacks of books and papers](https://commons.wikimedia.org/wiki/File:Laptop_on_desk_book_stacks_%28Unsplash%29.jpg), by Freddie Marriage (CC0 1.0).
- [A red squirrel eating on a woodland floor with patches of snow](https://commons.wikimedia.org/wiki/File:Gathering_for_long_winter_%28Unsplash%29.jpg), by Martin Arusalu (CC0 1.0).
- [An American crocodile facing the camera with its teeth showing](https://commons.wikimedia.org/wiki/File:American_Crocodile_%2853496769135%29.jpg), by Chuck Dryer, National Park Service (Public domain).
- [A saltwater crocodile sliding down a muddy bank into the water](https://commons.wikimedia.org/wiki/File:Saltwater_Crocodile_%28Crocodylus_porosus%29_Entering_the_Water.jpg), by Sultan Ahmed 09 (CC0 1.0).
- [A grey reef shark swimming past a coral reef, with another behind it](https://commons.wikimedia.org/wiki/File:Carcharhinus_amblyrhynchos_jarvis_island_2.jpg), by Eric Johnson, NOAA Corps (Public domain).
- [A tawny owl perched on a bare branch](https://commons.wikimedia.org/wiki/File:Owl_The_Nightbird.jpg), by Lepale (CC0 1.0).

The sample film in `demo/video` is a ten-second cut, made smaller, of [Big Buck Bunny](https://peach.blender.org/about/), (c) copyright 2008, Blender Foundation / www.bigbuckbunny.org. It comes from the [Sunflower version](http://bbb3d.renderfarming.net/) by Janus Bager Kristensen, 2013. Both are under [CC BY 3.0](https://creativecommons.org/licenses/by/3.0/), which asks for this credit wherever the film is shown.

## Keeping This Page Current

When Demo Kit adds a new framework, service, or third-party package that becomes part of the user-facing workflow, update this page and the package README together. Credits should explain the practical help we get from a dependency, not just list a package name.
