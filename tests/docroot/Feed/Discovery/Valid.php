<?php return [
    'mime'    => "text/html",
    'content' => <<<MESSAGE_BODY
<html>
<title>Example article</title>
<link rel="alternate" type="application/rss+xml" href="http://localhost:50034/Feed/Discovery/Feed" title="Feed">
<link rel="alternate" type="application/rss+xml" href="http://localhost:50034/Feed/Discovery/Missing" title="404">
</html>
MESSAGE_BODY
];
