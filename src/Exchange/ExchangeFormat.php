<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace App\Exchange;

/**
 * What both sides of an exchange have to agree on. docs/exchange.md describes the format,
 * docs/cug-exchange-1.schema.json is the exact form, and a test compares it with the reader.
 */
final class ExchangeFormat
{
    public const string NAME = 'cug-exchange';
    public const int VERSION = 1;
    public const string EXTENSION = 'cug.json';

    /** Small enough that even the worst JSON of this size fits into PHP's memory. */
    public const int MAX_BYTES = 4_000_000;
    public const int MAX_DEPTH = 12;
    public const int MAX_VENUES = 500;
    /** Spaces, equipment and links of all venues together. */
    public const int MAX_PARTS = 5000;
    public const int MAX_ORIGINS = 20;
    public const int MAX_SOURCES = 50;
    public const int MAX_ATTRIBUTION = 10;

    /**
     * Characters that have no place in a text: PostgreSQL can't store the first, and the
     * others can make a page show something else than what is there.
     */
    public const string FORBIDDEN = '/[\x{0}-\x{8}\x{B}\x{C}\x{E}-\x{1F}\x{7F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';
}
