<?php

namespace App\Support;

/**
 * Places where a person can list the shop, a script or the affiliate
 * programme. Only places that do not demand a payment or a link back for the
 * basic listing, because search engines treat traded links as spam.
 */
class ListingPlaces
{
    public const CHECKED_ON = '2026-12-29';

    public const GROUPS = ['directory' => 'Software directories', 'affiliate' => 'Affiliate directories', 'network' => 'Affiliate networks that sell for you'];

    public const ALL = [
        'alternativeto' => ['group' => 'directory', 'name' => 'AlternativeTo', 'url' => 'https://alternativeto.net/', 'cost' => 'Free', 'tip' => 'Add one script at a time and name the products it replaces. An editor reviews it.'],
        'saashub' => ['group' => 'directory', 'name' => 'SaaSHub', 'url' => 'https://www.saashub.com/services/submit', 'cost' => 'Free', 'tip' => 'Use an email on your own domain. List categories and competitors.'],
        'g2' => ['group' => 'directory', 'name' => 'G2', 'url' => 'https://sell.g2.com/create-a-profile', 'cost' => 'Free profile', 'tip' => 'Ask real buyers for honest reviews once your profile is approved.'],
        'capterra' => ['group' => 'directory', 'name' => 'Capterra', 'url' => 'https://www.capterra.com/vendors/', 'cost' => 'Free basic listing', 'tip' => 'Skip the paid clicks until you know what a visitor is worth to you.'],
        'producthunt' => ['group' => 'directory', 'name' => 'Product Hunt', 'url' => 'https://www.producthunt.com/', 'cost' => 'Free', 'tip' => 'Launch your best script or a free tool, on a day you can answer comments.'],
        'crozdesk' => ['group' => 'directory', 'name' => 'Crozdesk', 'url' => 'https://vendor.revleads.com/user/signup', 'cost' => 'Free', 'tip' => 'Business buyers compare products here.'],
        'softwaresuggest' => ['group' => 'directory', 'name' => 'SoftwareSuggest', 'url' => 'https://www.softwaresuggest.com/vendors', 'cost' => 'Free basic listing', 'tip' => 'Needs a business email address.'],
        'showhn' => ['group' => 'directory', 'name' => 'Hacker News (Show HN)', 'url' => 'https://news.ycombinator.com/submit', 'cost' => 'Free', 'tip' => 'Only for something people can try at once, such as a free tool. Never ask for votes.'],
        'affidex' => ['group' => 'affiliate', 'name' => 'AffiDex', 'url' => 'https://affidex.cc/list-your-affiliate-program', 'cost' => 'Free, with a waiting list', 'tip' => 'Works with any tracking system, including ours.'],
        'affylist' => ['group' => 'affiliate', 'name' => 'AffyList', 'url' => 'https://affylist.com/submit-new', 'cost' => 'Free', 'tip' => 'Aimed at software for businesses.'],
        'affiliatewatch' => ['group' => 'affiliate', 'name' => 'Affiliate.Watch', 'url' => 'https://affiliate.watch/', 'cost' => 'Free basic listing', 'tip' => 'Choose the free option.'],
        'affiliateprograms' => ['group' => 'affiliate', 'name' => 'AffiliatePrograms.com', 'url' => 'https://www.affiliateprograms.com/directory', 'cost' => 'Free if accepted', 'tip' => 'An editor decides.'],
        'postaffiliatepro' => ['group' => 'affiliate', 'name' => 'Post Affiliate Pro directory', 'url' => 'https://www.postaffiliatepro.com/affiliate-program-directory/', 'cost' => 'Free', 'tip' => 'A general directory of affiliate programmes.'],
        'jvzoo' => ['group' => 'network', 'name' => 'JVZoo', 'url' => 'https://www.jvzoo.com/', 'cost' => 'Free to join. 5% a sale with your own Stripe or PayPal, 8.5% if they take the payment', 'tip' => 'Buyers pay through JVZoo, so licences must be issued by hand in admin.'],
        'warriorplus' => ['group' => 'network', 'name' => 'WarriorPlus', 'url' => 'https://warriorplus.com/', 'cost' => 'Free to join. 4.9% + $0.10 a sale', 'tip' => 'Buyers pay through WarriorPlus into your PayPal or Stripe. Issue licences by hand in admin.'],
        'digistore24' => ['group' => 'network', 'name' => 'Digistore24', 'url' => 'https://www.digistore24.com/', 'cost' => 'Free to join. From 2.9% + $1 a sale', 'tip' => 'They sell to the buyer and pay you. Check first that they can pay you in your country.'],
        'clickbank' => ['group' => 'network', 'name' => 'ClickBank', 'url' => 'https://www.clickbank.com/', 'cost' => '$49.95 once, then 7.5% + $1 a sale', 'tip' => 'Costs money, so leave it for later. Check first that they accept sellers in your country.'],
    ];
}
