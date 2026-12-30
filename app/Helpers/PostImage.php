<?php

namespace Helpers;

/** Public URL of a news/event cover, falling back to the federation artwork. */
class PostImage
{
    public const DEFAULT_URL = '/assets/images/default-post.jpg';

    public static function url(?string $filename): string
    {
        return $filename ? '/uploads/posts/' . $filename : self::DEFAULT_URL;
    }
}
