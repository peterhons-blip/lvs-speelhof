<?php

namespace App\Services;

/** Only fixed messages or validated numeric SOAP result codes; never raw profile data or SOAP faults. */
final class StaffLookupException extends \RuntimeException
{
}
