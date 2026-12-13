<?php

declare(strict_types=1);

namespace Library;

/** A library rule was broken (book already lent, member at their limit...). The message is shown to staff. */
final class RuleError extends \RuntimeException
{
}
