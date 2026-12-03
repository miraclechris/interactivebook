<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// Psalm stubs that tell taint analysis where Moodle reads user input and where it runs SQL.

/**
 * @psalm-taint-source input
 * @return mixed
 */
function required_param($parname, $type) {}

/**
 * @psalm-taint-source input
 * @return mixed
 */
function optional_param($parname, $default, $type) {}

/**
 * @psalm-taint-source input
 * @return mixed
 */
function data_submitted() {}

abstract class moodle_database {
    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function get_records_sql($sql, ?array $params = null, $limitfrom = 0, $limitnum = 0) {}

    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function get_record_sql($sql, ?array $params = null, $strictness = IGNORE_MISSING) {}

    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function get_field_sql($sql, ?array $params = null, $strictness = IGNORE_MISSING) {}

    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function get_fieldset_sql($sql, ?array $params = null) {}

    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function get_records_sql_menu($sql, ?array $params = null, $limitfrom = 0, $limitnum = 0) {}

    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function get_recordset_sql($sql, ?array $params = null, $limitfrom = 0, $limitnum = 0) {}

    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function count_records_sql($sql, ?array $params = null) {}

    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function record_exists_sql($sql, ?array $params = null) {}

    /**
     * @psalm-taint-sink sql $sql
     * @return mixed
     */
    public function execute($sql, ?array $params = null) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function get_records_select($table, $select, ?array $params = null, $sort = '', $fields = '*', $limitfrom = 0, $limitnum = 0) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function get_record_select($table, $select, ?array $params = null, $fields = '*', $strictness = IGNORE_MISSING) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function get_field_select($table, $return, $select, ?array $params = null, $strictness = IGNORE_MISSING) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function get_fieldset_select($table, $return, $select, ?array $params = null) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function count_records_select($table, $select, ?array $params = null, $countitem = "COUNT('x')") {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function record_exists_select($table, $select, ?array $params = null) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function delete_records_select($table, $select, ?array $params = null) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function set_field_select($table, $newfield, $newvalue, $select, ?array $params = null) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function get_records_select_menu($table, $select, ?array $params = null, $sort = '', $fields = '*', $limitfrom = 0, $limitnum = 0) {}

    /**
     * @psalm-taint-sink sql $select
     * @return mixed
     */
    public function get_recordset_select($table, $select, ?array $params = null, $sort = '', $fields = '*', $limitfrom = 0, $limitnum = 0) {}
}
