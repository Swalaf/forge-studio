{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">
<channel>
    <title>{{ \App\Support\Seo::siteName() }}</title>
    <link>{{ route('blog.index') }}</link>
    <description>Guides and comparisons for self-hosted PHP and Laravel scripts.</description>
    <atom:link href="{{ route('seo.feed') }}" rel="self" type="application/rss+xml"/>
@foreach ($articles as $article)
    <item>
        <title>{{ $article->title }}</title>
        <link>{{ $article->url() }}</link>
        <guid>{{ $article->url() }}</guid>
        <pubDate>{{ $article->publish_at->toRssString() }}</pubDate>
        <description>{{ $article->excerpt }}</description>
    </item>
@endforeach
</channel>
</rss>
