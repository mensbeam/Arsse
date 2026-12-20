<?php return [
    'code'    => 200,
    'cache'   => false,
    'mime'    => "application/rss+xml",
    'fields' => [
        "Last-Modified: Thu, 18 May 1995 15:21:36 GMT",
        "Last-Modified: Thu, 18 May 2000 15:21:36 GMT",
        "Last-Modified: Sun, 19 May 2002 15:21:36 GMT",
    ],
    'content' => <<<MESSAGE_BODY
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title>Test feed</title>
    <link>http://localhost:50034/</link>
    <description>A basic feed for testing</description>

    <item>
        <description>Sample article 1</description>
    </item>
    <item>
        <description>Sample article 2</description>
    </item>
    <item>
        <description>Sample article 3</description>
    </item>
</channel>
</rss>
MESSAGE_BODY
];
