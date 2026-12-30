<?php

/*
 | Business leads: which businesses each of our apps may write to, and what the
 | first message says. Businesses come from OpenStreetMap (© OpenStreetMap
 | contributors, ODbL), and only where they published an email themselves.
 |
 | {business} is replaced by the business name. A pitch with a "product" is only
 | used while that script is on sale, and may use {price}. A pitch with "markets"
 | is only used in those countries. One with "hold" always waits for the owner,
 | even when messages go out without approval.
 | Forex Signals Live is left out on purpose: it has its own partner finder, and
 | trading signals should not be pitched to strangers.
 */

return [

    /*
     | Where we look, keyed by ISO country code. Only add a country whose law lets
     | a business write first and offer a way out. Left out on purpose, because they
     | want consent first or treat small traders as private people: Canada, the
     | Philippines, the United Kingdom and the EU. Australia restricts harvested lists.
     |
     | "areas" are ISO codes on OpenStreetMap; large countries are split and each
     | search takes the next one. "skip" lists businesses we do not write to there.
     */
    'markets' => [
        'US' => [
            'name' => 'United States',
            'timezone' => 'America/Chicago',
            'areas' => ['US-CA', 'US-NY', 'US-FL', 'US-TX', 'US-WA', 'US-CO', 'US-MA', 'US-IL', 'US-PA', 'US-OR', 'US-NC', 'US-GA'],
            // Patient messages fall under health privacy law, which SwiftDesk is not certified for.
            'skip' => ['amenity=dentist', 'amenity=clinic', 'healthcare=optometrist', 'healthcare=laboratory'],
        ],
        'IN' => ['name' => 'India', 'timezone' => 'Asia/Kolkata', 'areas' => ['IN']],
        'NG' => ['name' => 'Nigeria', 'timezone' => 'Africa/Lagos', 'areas' => ['NG']],
    ],

    // The daily search waits while this many drafts are still unread.
    'max_waiting' => 1500, // room for one full round of every area
    // Keeps one kind of business (mostly hotels) from filling the whole list.
    'max_new_per_pitch' => 40,

    'servers' => [
        'https://overpass-api.de/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
    ],

    // The day the daily limit counts. Office hours follow each business's own market.
    'timezone' => 'Africa/Lagos',
    'send_from_hour' => 9,
    'send_until_hour' => 17,
    'follow_up_days' => 7,
    'max_daily_limit' => 25,

    'apps' => [
        'swiftforge' => 'SwiftForge',
        'springhire' => 'SpringHire',
        'swiftkudi' => 'SwiftKudi',
        'swiftaza' => 'SwiftAza',
    ],

    // The first pitch that matches a business is the only one it ever gets.
    'pitches' => [
        'swiftaza-merchant' => [
            'app' => 'swiftaza',
            'match' => ['payment:bitcoin=yes', 'payment:cryptocurrencies=yes', 'payment:lightning=yes', 'currency:XBT=yes'],
            'url' => 'https://swiftaza.top/',
            'subject' => 'Taking crypto payments at {business}',
            'body' => "I saw that {business} accepts crypto, so I thought SwiftAza may be useful to you.\n\nIt is a free wallet where only you hold the keys. You can send a customer a payment link or show a QR code that already has the right coin and network filled in, which avoids payments sent on the wrong network. Receiving is free.",
        ],
        'springhire-delivery' => [
            'app' => 'springhire',
            'hold' => true, // until enough drivers have signed up to be worth a visit
            'markets' => ['NG'],
            'match' => ['amenity=restaurant', 'amenity=fast_food', 'amenity=pharmacy', 'shop=supermarket', 'shop=convenience', 'shop=furniture', 'shop=electronics', 'shop=appliance', 'shop=laundry', 'shop=florist', 'shop=bakery', 'shop=wholesale', 'shop=hardware', 'office=logistics', 'office=courier'],
            'url' => 'https://springhire.ng/find-drivers',
            'subject' => 'Drivers and dispatch riders for {business}',
            'body' => "Does {business} ever need a driver or a dispatch rider?\n\nSpringHire lists drivers and riders across Nigeria whose documents have been checked. You can browse them for free by state, experience and type, and unlocking your first driver's phone number is free too. You can also post a driving job at no cost.",
        ],
        // People who build software for clients are the likeliest buyers of source code.
        'swiftforge-agency' => [
            'app' => 'swiftforge',
            'markets' => ['US', 'IN'],
            'match' => ['office=it', 'office=advertising_agency', 'office=graphic_design', 'office=telecommunication', 'office=web_design', 'shop=computer'],
            'path' => '/market',
            'subject' => 'Ready-made software for {business} clients',
            'body' => "Do clients ask {business} for things like an online course site, a chat assistant, SMS or email marketing?\n\nSwiftForge sells finished products for exactly that, with the full source code. You buy one licence for each client's site, install it on their server and change the branding. Each one has a live demo, so you can judge the work before you pay.",
        ],
        'swiftforge-lms' => [
            'app' => 'swiftforge',
            'product' => 'SwiftLms',
            'match' => ['amenity=school', 'amenity=college', 'amenity=university', 'amenity=training', 'amenity=language_school', 'amenity=music_school', 'amenity=driving_school', 'office=educational_institution'],
            'subject' => 'Online courses for {business}',
            'body' => "Have you thought about offering some of your classes online at {business}?\n\nSwiftLms is a website script for running your own online academy and selling courses, with payments through Stripe, Paystack or Kora. You pay {price} once, there is no monthly fee to us, and we can install it for you if you prefer.",
        ],
        'swiftforge-desk' => [
            'app' => 'swiftforge',
            'product' => 'SwiftDesk',
            'match' => ['tourism=hotel', 'tourism=guest_house', 'tourism=hostel', 'tourism=motel', 'leisure=resort', 'amenity=dentist', 'amenity=clinic', 'amenity=car_rental', 'healthcare=optometrist', 'healthcare=laboratory', 'shop=beauty', 'shop=hairdresser', 'office=estate_agent', 'office=travel_agent'],
            'subject' => 'Answering customer messages at {business}',
            'body' => "Do customers message {business} on WhatsApp or Instagram when nobody is free to answer?\n\nSwiftDesk is an AI receptionist that replies to them on WhatsApp, Instagram, TikTok and Telegram at any hour. You pay {price} once, with no monthly fee to us, and we can set it up for you.",
        ],
        'swiftkudi-hiring' => [
            'app' => 'swiftkudi',
            'markets' => ['NG'],
            'match' => ['office=company', 'office=it', 'office=lawyer', 'office=accountant', 'office=architect', 'office=graphic_design', 'office=advertising_agency', 'office=ngo', 'office=coworking', 'shop=clothes', 'shop=shoes', 'shop=computer', 'shop=mobile_phone', 'shop=photo', 'shop=tailor', 'craft=tailor', 'craft=electrician', 'craft=plumber', 'craft=carpenter', 'craft=photographer', 'craft=printer'],
            'url' => 'https://swiftkudi.com/',
            'subject' => 'Hiring at {business}',
            'body' => "Is {business} hiring, or looking for help with a small job?\n\nSwiftKudi is a jobs and services site for Nigeria. You can post a job for free, and people apply to you directly, with no agent in between. If you offer a service yourselves, you can also be listed so that customers near you can find you.",
        ],
    ],

];
