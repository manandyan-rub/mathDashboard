<?php

namespace Tests\Feature\RssToInstagram;

use App\Services\FeedReader;
use RuntimeException;
use Tests\TestCase;

class FeedReaderTest extends TestCase
{
    public function test_it_reads_rss_2_with_enclosures_media_and_relative_links(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/" xmlns:content="http://purl.org/rss/1.0/modules/content/">
  <channel>
    <title>Example</title>
    <item>
      <title><![CDATA[Հայաստան &amp; world]]></title>
      <link>/news/2</link>
      <guid>news-2</guid>
      <description><![CDATA[<p>Short <b>summary</b></p>]]></description>
      <content:encoded><![CDATA[<p>Full body</p><img src="/img/inline.jpg">]]></content:encoded>
      <enclosure url="https://cdn.example.com/2.jpg" type="image/jpeg" length="1"/>
      <pubDate>Tue, 01 Dec 2026 10:00:00 +0400</pubDate>
    </item>
    <item>
      <title>Second</title>
      <link>https://example.com/news/1</link>
      <media:content url="https://cdn.example.com/1.jpg" medium="image"/>
    </item>
    <item>
      <title>Inline image only</title>
      <link>https://example.com/news/0</link>
      <description><![CDATA[<img src="/img/0.png"> text]]></description>
    </item>
  </channel>
</rss>
XML;

        $entries = (new FeedReader)->parse($xml, 'https://example.com/rss');

        $this->assertCount(3, $entries);
        $this->assertSame('news-2', $entries[0]->guid);
        $this->assertSame('https://example.com/news/2', $entries[0]->url);
        $this->assertSame('Հայաստան & world', $entries[0]->title);
        $this->assertSame('Short summary', $entries[0]->summary);
        $this->assertStringContainsString('Full body', $entries[0]->body);
        $this->assertSame('https://cdn.example.com/2.jpg', $entries[0]->imageUrl);
        $this->assertSame('2026-12-01T06:00:00+00:00', $entries[0]->publishedAt->utc()->toIso8601String());

        $this->assertSame('https://example.com/news/1', $entries[1]->guid, 'guid falls back to the link');
        $this->assertSame('https://cdn.example.com/1.jpg', $entries[1]->imageUrl);
        $this->assertSame('https://example.com/img/0.png', $entries[2]->imageUrl);
    }

    public function test_it_reads_atom(): void
    {
        $xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
  <title>Atom example</title>
  <entry>
    <title>Atom entry</title>
    <link rel="alternate" href="https://example.com/a/1"/>
    <link rel="enclosure" type="image/png" href="https://example.com/a/1.png"/>
    <id>tag:example.com,2026:1</id>
    <published>2026-11-30T12:00:00Z</published>
    <summary>Atom summary</summary>
  </entry>
</feed>
XML;

        $entries = (new FeedReader)->parse($xml);

        $this->assertCount(1, $entries);
        $this->assertSame('tag:example.com,2026:1', $entries[0]->guid);
        $this->assertSame('https://example.com/a/1', $entries[0]->url);
        $this->assertSame('Atom summary', $entries[0]->summary);
        $this->assertSame('https://example.com/a/1.png', $entries[0]->imageUrl);
    }

    public function test_it_rejects_html(): void
    {
        $this->expectException(RuntimeException::class);

        (new FeedReader)->parse('<html><body>Not a feed</body></html>');
    }
}
