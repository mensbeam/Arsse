<?php

/** @license MIT
 * Copyright 2017 J. King, Dustin Wilson et al.
 * See LICENSE and AUTHORS files for details */

declare(strict_types=1);

namespace JKingWeb\Arsse\TestCase\Feed;

use JKingWeb\Arsse\Arsse;
use JKingWeb\Arsse\Database;
use JKingWeb\Arsse\Db\Transaction;
use JKingWeb\Arsse\FeedReader;
use JKingWeb\Arsse\Misc\URL;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[Group('slow')]
#[CoversClass(FeedReader::class)]
class TestFetching extends \JKingWeb\Arsse\Test\AbstractTest {
    protected static $host = "http://localhost:50034/";
    protected $base = "";

    public static function setUpBeforeClass(): void {
        static::startMockServer();
    }

    public function setUp(): void {
        if (!extension_loaded('curl')) {
            $this->markTestSkipped("Feed fetching tests are only accurate with curl enabled.");
        }
        $this->base = self::$host."Feed/";
        parent::setUp();
        self::setConf();
        Arsse::$db = \Phake::mock(Database::class);
        $tr = \Phake::mock(Transaction::class);
        \Phake::when(Arsse::$db)->begin()->thenReturn($tr);
    }

    public function testHandle400(): void {
        $this->assertException("transmissionError", "Feed");
        $r = new FeedReader;
        $r->fetchFeed($this->base."Fetching/Error?code=400");
    }

    public function testHandle401(): void {
        $this->assertException("unauthorized", "Feed");
        $r = new FeedReader;
        $r->fetchFeed($this->base."Fetching/Error?code=401");
    }

    public function testHandle403(): void {
        $this->assertException("forbidden", "Feed");
        $r = new FeedReader;
        $r->fetchFeed($this->base."Fetching/Error?code=403");
    }

    public function testHandle404(): void {
        $this->assertException("invalidUrl", "Feed");
        $r = new FeedReader;
        $r->fetchFeed($this->base."Fetching/Error?code=404");
    }

    public function testHandle500(): void {
        $this->assertException("transmissionError", "Feed");
        $r = new FeedReader;
        $r->fetchFeed($this->base."Fetching/Error?code=500");
    }

    public function testHandleARedirectLoop(): void {
        $this->assertException("maxRedirect", "Feed");
        $r = new FeedReader;
        $r->fetchFeed($this->base."Fetching/EndlessLoop?i=0");
    }

    public function testHandleAnOverlyLargeFeed(): void {
        Arsse::$conf->fetchSizeLimit = 512;
        $this->assertException("maxSize", "Feed");
        $r = new FeedReader;
        $r->fetchFeed($this->base."Fetching/TooLarge");
    }

    public function testHandleACertificateError(): void {
        $this->assertException("invalidCertificate", "Feed");
        $r = new FeedReader();
        $r->fetchFeed("https://localhost:50034/");
    }

    public function testHandleATimeout(): void {
        Arsse::$conf->fetchTimeout = 0.1;
        $this->assertException("timeout", "Feed");
        $r = new FeedReader();
        $r->fetchFeed($this->base."Fetching/Timeout");
    }

    public function testFetchWithCustomUserAgent(): void {
        $exp = "Custom";
        $r = new FeedReader;
        $f = $r->fetchFeed($this->base."Fetching/UserAgent", $r->makeHeaders($this->base."Fetching/UserAgent", "", "", $exp));
        $this->assertSame($exp, $f->title->plain);
        $this->assertSame("Partial content", $f->entries[0]->content->plain);
        // Scraping should also use the custom UA
        $exp = 'Custom';
        $f = $r->fetchFeed($this->base."Fetching/UserAgent", $r->makeHeaders($this->base."Fetching/UserAgent", "", "", "Custom"), null, true);
        $this->assertSame("Custom", $f->extra->title);
        $this->assertSame($exp, $f->entries[0]->extra->scrapedContent);
        // Explicit scraping should, too
        $this->assertSame($exp, $r->scrapeArticle($this->base."Scraping/UserAgent", $r->makeHeaders($this->base."Fetching/UserAgent", "", "", "Custom")));
    }

    public function testFetchWithCookie(): void {
        $exp = '{"a":"b","c":"d"}';
        $in = "a=b; c=d";
        $r = new FeedReader;
        $f = $r->fetchFeed($this->base."Fetching/Cookie", $r->makeHeaders($this->base."Fetching/Cookie", "", "", null, $in));
        $this->assertSame($exp, $f->extra->title);
        $this->assertSame("<p>Partial content</p>", $f->entries[0]->extra->content);
        // Scraping should also use the cookie
        $f = $r->fetchFeed($this->base."Fetching/Cookie", $r->makeHeaders($this->base."Fetching/Cookie", "", "", null, $in), null, true);
        $this->assertSame($exp, $f->extra->title);
        $this->assertSame($exp, $f->entries[0]->extra->scrapedContent);
        // Explicit scraping should, too
        $this->assertSame($exp, $r->scrapeArticle($this->base."Scraping/Cookie", $r->makeHeaders($this->base."Scraping/Cookie", "", "", null, $in)));
    }

    public function testFetchWithCredentials(): void {
        $url = URL::normalize($this->base."Scraping/FeedPW", "user", "pass");
        $r = new FeedReader;
        $f = $r->fetchFeed($url, $r->makeHeaders($url, "", "", null, "a=b; c=d"));
        $this->assertSame('Test feed', $f->extra->title);
        $this->assertSame("<p>Partial content</p>", $f->entries[0]->extra->content);
        // Scraping should also use the credentials
        $f = $r->fetchFeed($url, $r->makeHeaders($url, "", "", null, "a=b; c=d"), null, true);
        $this->assertSame('Test feed', $f->extra->title);
        $exp = '<p>Partial content, followed by more content</p>';
        $this->assertSame($exp, $f->entries[0]->extra->scrapedContent);
        // Explicit scraping should, too
        $this->assertSame($exp, $r->scrapeArticle($this->base."Scraping/DocumentPW", $r->makeHeaders($url, "", "", null, "a=b; c=d")));
    }
}
