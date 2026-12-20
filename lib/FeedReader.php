<?php
/** @license MIT
 * Copyright 2017 J. King, Dustin Wilson et al.
 * See LICENSE and AUTHORS files for details */

declare(strict_types=1);

namespace JKingWeb\Arsse;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\HttpFactory;
use JKingWeb\Arsse\Feed\EntryExtras;
use JKingWeb\Arsse\Feed\Exception as FeedException;
use JKingWeb\Arsse\Feed\FeedExtras;
use JKingWeb\Arsse\Misc\Date;
use MensBeam\Lax\Discovery;
use MensBeam\Lax\Entry;
use MensBeam\Lax\Exception as LaxException;
use MensBeam\Lax\Feed;
use MensBeam\Lax\Icon;
use MensBeam\Lax\Lax;
use MensBeam\Lax\LaxOptions;
use MensBeam\Lax\Parser\Parser;
use Uri\WhatWg\Url;

class FeedReader extends Lax {
    public function __construct() {
        $client = new Client(['timeout' => Arsse::$conf->fetchTimeout]);
        $factory = new HttpFactory;
        $options = new LaxOptions(10, Arsse::$conf->fetchSizeLimit);
        parent::__construct($client, $factory, $factory, $options);
    }

    public function fetchFeed(Url|string $url, array $headers = [], ?int $feedID = null, bool $scrape = false): Feed {
        try {
            $feed = parent::fetchFeed($url, $headers);
        } catch (LaxException|GuzzleException $e) {
            $url = $url instanceof Url ? $url->toAsciiString() : $url;
            throw new FeedException("", ['url' => $url], $e);
        }
        $feed->extra = new FeedExtras;
        $feed->extra->modified = !$feed->meta->notModified;
        $feed->extra->nextFetch = $this->computeNextFetch($feed);
        if ($feed->meta->notModified) {
            return $feed;
        }
        $feed->extra->title = $feed->title->xhtml
            ?? $feed->title->html
            ?? $feed->title->loose
            ?? ($feed->title ? str_replace(["<", "&"], ["&lt;", "&amp;"], $feed->title->plain) : null);
        // ensure read isolation
        $tr = Arsse::$db->begin();
        // examine each entry
        $dedup = [];
        foreach ($feed->entries as $entry) {
            $entry->extra = new EntryExtras;
            $entry->extra->content = $entry->content->xhtml
                ?? $entry->content->html
                ?? $entry->content->loose
                ?? ($entry->content ? str_replace(["<", "&"], ["&lt;", "&amp;"], $entry->content->plain) : null)
                ?? $entry->summary->xhtml
                ?? $entry->summary->html
                ?? $entry->summary->loose
                ?? ($entry->summary ? str_replace(["<", "&"], ["&lt;", "&amp;"], $entry->summary->plain) : null);
            // NOTE: Historically when using the Picofeed library article
            //   content would be wrapped in a paragraph if there were no
            //   enclosing element. In order to keep the same content hashes
            //   we'll replicate this behaviour even though it is not actually
            //   desirable for any reason other than backeards compatibility.
            if ((trim($entry->extra->content ?? "")[0] ?? "<") !== "<") {
                $entry->extra->content = "<p>{$entry->extra->content}</p>";
            }
            $entry->extra->title = $entry->title->xhtml
                ?? $entry->title->html
                ?? $entry->title->loose
                ?? ($entry->title ? str_replace(["<", "&"], ["&lt;", "&amp;"], $entry->title->plain) : null);
            // hash the contents, URl, and title of the entry together in
            //   various ways. This allows us to both more reliably identify
            //   entries which do not have IDs, and detect changes in the
            //   content of entries in case update-dates are not provided
            $content = $entry->extra->content.(isset($entry->enclosures[0]->url) ? $entry->enclosures[0]->url->toAsciiString() : "").($entry->enclosures[0]->type ?? "");
            $entry->extra->urlTitleHash = (isset($entry->link) || isset($entry->title)) ? hash('sha256', (isset($entry->link) ? $entry->link->toAsciiString() : "").$entry->extra->title) : "";
            $entry->extra->urlContentHash = (isset($entry->link) || strlen($content)) ? hash('sha256', (isset($entry->link) ? $entry->link->toAsciiString() : "").$content) : "";
            $entry->extra->titleContentHash = (isset($entry->title) || strlen($content)) ? hash('sha256', ($entry->extra->title).$content) : "";
            $entry->extra->id = isset($entry->id) ? hash('sha256', $entry->id) : null;
            // deduplicate the entry against other seen entries; some feed generators will include an entry each time an article is modified
            foreach ($dedup as $index => $check) {
                // if the two items both have IDs and they differ, they do not match, regardless of hashes
                if ($entry->id && $check->id && $entry->id !== $check->id) {
                    continue;
                }
                // if the two items have the same ID or any one hash matches, they are two versions of the same item
                if (
                    ($entry->id && $check->id && $entry->id === $check->id)
                    || ($entry->extra->urlTitleHash && $entry->extra->urlTitleHash === $check->extra->urlTitleHash)
                    || ($entry->extra->urlContentHash && $entry->extra->urlContentHash === $check->extra->urlContentHash)
                    || ($entry->extra->titleContentHash && $entry->extra->titleContentHash === $check->extra->titleContentHash)
                ) {
                    if (// because newsfeeds are usually ordered newest-first, the later item should only be used if...
                        // the later item has an update date and the existing item does not
                        ($entry->dateModified && !$check->dateModified)
                        // the later item has an update date newer than the existing item's
                        || ($entry->dateModified && $check->dateModified && $entry->dateModified->getTimestamp() > $check->dateModified->getTimestamp())
                        // neither item has update dates, both have publish dates, and the later item has a newer publish date
                        || (!$entry->dateModified && !$check->dateModified && $entry->dateCreated && $check->dateCreated && $entry->dateCreated->getTimestamp() > $check->dateCreated->getTimestamp())
                    ) {
                        // if the later item should be used, replace the existing one
                        $dedup[$index] = $entry;
                        continue 2;
                    } else {
                        // otherwise skip the item
                        continue 2;
                    }
                }
            }
            // if there was no match, add the item
            $dedup[] = $entry;
        }
        // ascertain whether the deduplicated entries are new or updated; the other entries can be ignored
        if (!$feedID) {
            // if no feed ID is provided all entries are new because we have nothing to compare against
            $feed->extra->newEntries = $dedup;
        } else {
            // get as many of the latest articles in the database as there are entries in the feed
            $articles = Arsse::$db->subscriptionMatchLatest($feedID, sizeof($feed->entries))->getAll();
            // ascertain whether entries in the feed are existing, new, or changed based on these latest articles
            [$new, $updated] = $this->matchEntries($dedup, $articles);
            // check whether any new entries are actually updated by looking for their IDs further back in the database
            if ($new) {
                $ids = [];
                $hashesUT = [];
                $hashesUC = [];
                $hashesTC = [];
                foreach ($new as $entry) {
                    if ($entry->extra->id) {
                        $ids[] = $entry->extra->id;
                    }
                    if ($entry->extra->urlTitleHash) {
                        $hashesUT[] = $entry->extra->urlTitleHash;
                    }
                    if ($entry->extra->urlContentHash) {
                        $hashesUC[] = $entry->extra->urlContentHash;
                    }
                    if ($entry->extra->titleContentHash) {
                        $hashesTC[] = $entry->extra->titleContentHash;
                    }
                }
                $articles = Arsse::$db->subscriptionMatchIds($feedID, $ids, $hashesUT, $hashesUC, $hashesTC)->getAll();
                [$new, $updated2] = $this->matchEntries($new, $articles);
                // merge the two change-lists, preserving keys
                $updated = array_combine(array_merge(array_keys($updated), array_keys($updated2)), array_merge($updated, $updated2));
                // save the list of new and updated entries in the feed structure
                $feed->extra->newEntries = $new;
                $feed->extra->updatedEntries = $updated;
            }
        }
        // if there are no new entries, note this; we only care about feeds which have new or updated entries
        if (!$feed->extra->newEntries && !$feed->extra->updatedEntries) {
            $feed->extra->modified = false;
            return $feed;
        }
        // if scraping was requested, scrape the modified articles
        if ($scrape) {
            foreach ([...$feed->extra->newEntries, ...$feed->extra->updatedEntries] as $entry) {
                $headersClean = $this->excludeForeignCredentials($url, $entry->link, $headers);
                try {
                    $entry->extra->scrapedContent = $this->scrapeArticle($entry->link, $headersClean);
                } catch (FeedException $e) {}
            }
        }
        return $feed;
    }

    public function fetchFeedIcon(?int $feedID, Feed $feed, array $headers): ?Icon {
        $now = Arsse::$obj->get(\DateTimeImmutable::class);
        // remove caching header-fields from the list
        $baseHeaders = $headers;
        unset($baseHeaders['If-Modified-Since']);
        unset($baseHeaders['If-None-Match']);
        $info = $feedID ? Arsse::$db->iconPropertiesGet(null, $feedID, true, false) : [];
        if ($info && $url = Parser::parseUrl($info['url'])) {
            if ($info['next_fetch'] && $now->getTimestamp() < Date::normalize($info['next_fetch'], "sql")->getTimestamp()) {
                return null;
            }
            // add caching header-fields
            $headers = $baseHeaders;
            $headers['If-Modified-Since'] = Date::normalize($info['modified'], "sql");
            $headers['If-None-Match'] = $info['etag'];
            $headers = $this->excludeForeignCredentials($feed->meta->url, $url, $headers);
            try {
                return $this->fetchIcon($info['url'], $headers);
            } catch (LaxException $e) {}
        }
        if ($feed->icon) {
            $headers = $this->excludeForeignCredentials($feed->meta->url, $feed->icon, $baseHeaders);
            try {
                return $this->fetchIcon($feed->icon, $headers);
            } catch (LaxException $e) {}
        }
        foreach ([$feed->link, $feed->meta->url] as $url) {
            $headers = $this->excludeForeignCredentials($feed->meta->url, $url, $baseHeaders);
            try {
                return $this->fetchIcon($url, $headers);
            } catch (LaxException $e) {}
        }
        return null;
    }

    public function discover(Url|string $url, array $headers = []): Discovery {
        try {
            return parent::discover($url, $headers);
        } catch (LaxException|GuzzleException $e) {
            $url = $url instanceof Url ? $url->toAsciiString() : $url;
            throw new FeedException("", ['url' => $url], $e);
        }
    }

    public function discoverOrFail(Url|string $url, array $headers = []): Discovery {
        $out = $this->discover($url, $headers);
        if (!$out->defaultFeed()) {
            throw new FeedException("subscriptionNotFound", ['url' => $out->meta->url->toAsciiString()]);
        }
        return $out;
    }

    public function discoverAndFetchFeed(Url|string $url, array $headers = []): Feed {
        try {
            return parent::discoverAndFetchFeed($url, $headers);
        } catch (LaxException|GuzzleException $e) {
            $url = $url instanceof Url ? $url->toAsciiString() : $url;
            throw new FeedException("", ['url' => $url], $e);
        }
    }

    public function scrapeArticle(Url|string $url, array $headers = []): ?string {
        try {
            $out = parent::scrapeArticle($url, $headers);
            if (str_starts_with($out, '<div id="readability-page-1" class="page">')) {
                $out = preg_replace('/^<div id="readability-page-1" class="page">\s*|\s*<\/div>\s*$/s', "", $out);
            }
            return $out;
        } catch (LaxException|GuzzleException $e) {
            $url = $url instanceof Url ? $url->toAsciiString() : $url;
            throw new FeedException("", ['url' => $url], $e);
        }
    }

    public function makeHeaders(Url|string $url, string $lastModified = '', string $etag = '', ?string $userAgent = null, ?string $cookie = null): array {
        $out = ['User-Agent' => $userAgent ?? Arsse::$conf->fetchUserAgentString ?? sprintf('Arsse/%s', Arsse::VERSION)];
        $url = is_string($url) ? Parser::parseUrl($url) : $url;
        $user = $url ? $url->getUsername()  ?? "" : "";
        $pass = $url ? $url->getPassword()  ?? "" : "";
        if (strlen($user) || strlen($pass)) {
            $out['Authorization'] = "Basic ".base64_encode("$user:$pass");
        }
        if (strlen($lastModified)) {
            $out['If-Modified-Since'] = $lastModified;
        }
        if (strlen($etag)) {
            $out['If-None-Match'] = $etag;
        }
        if (isset($cookie)) {
            $out['Cookie'] = $cookie;
        }
        return $out;            
    }

    protected function matchEntries(array $entries, array $articles): array {
        $new = [];
        $edited = [];
        /** @var Entry $entry */
        foreach ($entries as $entry) {
            $found = false;
            foreach ($articles as $a) {
                // if the item has an ID and it doesn't match the article ID, the two don't match, regardless of hashes
                if ($entry->extra->id && $entry->extra->id !== $a['guid']) {
                    continue;
                }
                if (
                    // the item matches if the GUID matches...
                    ($entry->extra->id && $entry->extra->id === $a['guid'])
                    // ... or if any one of the hashes match
                    || ($entry->extra->urlTitleHash && $entry->extra->urlTitleHash === $a['url_title_hash'])
                    || ($entry->extra->urlContentHash && $entry->extra->urlContentHash === $a['url_content_hash'])
                    || ($entry->extra->titleContentHash && $entry->extra->titleContentHash === $a['title_content_hash'])
                ) {
                    if ($entry->dateModified && Date::transform($entry->dateModified, "sql") !== $a['edited']) {
                        // if the item has an edit timestamp and it doesn't match that of the article in the database, the the article has been edited
                        // we store the item index and database record ID as a key/value pair
                        $found = true;
                        $edited[$a['id']] = $entry;
                        break;
                    } elseif ($entry->extra->urlTitleHash !== $a['url_title_hash'] || $entry->extra->urlContentHash !== $a['url_content_hash'] || $entry->extra->titleContentHash !== $a['title_content_hash']) {
                        // if any of the hashes do not match, then the article has been edited
                        $found = true;
                        $edited[$a['id']] = $entry;
                        break;
                    } else {
                        // otherwise the item is unchanged and we can ignore it
                        $found = true;
                        break;
                    }
                }
            }
            if (!$found) {
                $new[] = $entry;
            }
        }
        return [$new, $edited];
    }

    protected function computeNextFetch(Feed $feed): \DateTimeImmutable {
        $now = Arsse::$obj->get(\DateTimeImmutable::class);
        if (!$feed->extra->modified) {
            if ($feed->meta->lastModified) {
                $diff = $now->getTimestamp() - $feed->meta->lastModified->getTimestamp();
                $offset = $this->normalizeDateDiff($diff);
            } else {
                // if no timestamp is available, fall back to three hours
                $offset = "3 hours";
            }
            return $now->modify("+".$offset);
        } else {
            // the algorithm for updated feeds (returning 200 rather than 304) uses the same parameters as for 304,
            // save that the last three intervals between item dates are computed, and if any two fall within
            // the same interval range, that interval is used (e.g. if the intervals are 23m, 12m, and 4h, the used
            // interval is "less than 30m"). If there is no commonality, the feed is checked in 1 hour.
            $offsets = [];
            $dates = array_unique(array_map(function (Entry $entry): int {
                return ($entry->dateModified ?? $entry->dateCreated)->getTimestamp();
            }, array_filter($feed->entries, function(Entry $entry): bool {
                return (bool) ($entry->dateModified || $entry->dateCreated);
            })), \SORT_NUMERIC);
            rsort($dates);
            if (sizeof($dates) > 3) {
                for ($a = 0; $a < 3; $a++) {
                    $diff = $dates[$a] - $dates[$a + 1];
                    $offsets[] = $this->normalizeDateDiff($diff);
                }
                if ($offsets[0] === $offsets[1] || $offsets[0] === $offsets[2]) {
                    return $now->modify("+".$offsets[0]);
                } elseif ($offsets[1] === $offsets[2]) {
                    return $now->modify("+".$offsets[1]);
                } else {
                    return $now->modify("+ 1 hour");
                }
            } else {
                return $now->modify("+ 1 hour");
            }
        }
    }

    public function nextFetchOnError(int $errCount): \DateTimeImmutable {
        $now = Arsse::$obj->get(\DateTimeImmutable::class);
        if ($errCount < 3) {
            $offset = "5 minutes";
        } elseif ($errCount < 15) {
            $offset = "3 hours";
        } else {
            $offset = "1 day";
        }
        return Date::normalize(Date::transform($now, "iso8601")." + ".$offset);
    }

    protected function normalizeDateDiff(int $diff): string {
        if ($diff < (30 * 60)) { // less than 30 minutes
            $offset = "15 minutes";
        } elseif ($diff < (60 * 60)) { // less than an hour
            $offset = "30 minutes";
        } elseif ($diff < (3 * 60 * 60)) { // less than three hours
            $offset = "1 hour";
        } elseif ($diff >= (36 * 60 * 60)) { // more than 36 hours
            $offset = "1 day";
        } else {
            $offset = "3 hours";
        }
        return $offset;
    }
}
