<?php

declare(strict_types=1);

namespace AdeMS\Pasar;

use RuntimeException;

/** Isian Pasar yang tidak bisa disimpan; pesannya ditampilkan ke user apa adanya. */
final class GagalPasar extends RuntimeException
{
}
