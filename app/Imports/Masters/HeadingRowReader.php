<?php

namespace App\Imports\Masters;

use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

/** Reads a sheet as rows keyed by snake_case heading ("Firm Name" becomes firm_name). */
class HeadingRowReader implements WithCalculatedFormulas, WithHeadingRow {}
