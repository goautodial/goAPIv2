<?php
 /**
 * @file        goBarge.php
 * @brief       API for Barging
 * @copyright   Copyright (C) GOautodial Inc.
 * @author      Chris Lomuntad <chris@goautodial.com>
 *
 * @par <b>License</b>:
 *  This program is free software: you can redistribute it and/or modify
 *  it under the terms of the GNU Affero General Public License as published by
 *  the Free Software Foundation, either version 3 of the License, or
 *  (at your option) any later version.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU Affero General Public License for more details.
 *
 *  You should have received a copy of the GNU Affero General Public License
 *  along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/

// Security issue #10022 reported by Muhammad Subhan: https://goautodial.org/issues/10022
// The legacy request does not establish ownership of the conference and phone.
$apiresults = ["result" => "error", "message" => "Legacy barge action is disabled"];
return;
