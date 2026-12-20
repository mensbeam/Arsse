<?php return [
    'mime'    => "application/rss+xml",
    'content' => <<<MESSAGE_BODY
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/">
<channel>
    <title>Test feed</title>
    <link>http://localhost:50034/</link>
    <description>Example newsfeed title</description>

    <item>
        <guid>http://localhost:50034/Feed/Fetching/Error?code=404</guid>
        <title>Missing article</title>
        <description>Partial content</description>
    </item>
    <item>
        <guid>http://localhost:50034/Feed/Scraping/Document</guid>
        <title>Example article</title>
        <description>Partial content</description>
    </item>
</channel>
</rss>
MESSAGE_BODY
];
