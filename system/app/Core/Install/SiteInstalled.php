<?php

declare(strict_types=1);

namespace App\Core\Install;

/** Sent once, when the installation wizard has finished: a module can give a new site what it starts with. */
final readonly class SiteInstalled {}
