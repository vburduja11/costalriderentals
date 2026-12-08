<?php

namespace App\Domain\Documents;

use RuntimeException;

/** A live document would print a value the owner has not approved yet (spec I7). */
final class DocumentNotReady extends RuntimeException {}
