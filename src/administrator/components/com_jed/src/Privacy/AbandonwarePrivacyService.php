<?php

/**
 * @package JED
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Privacy;

// No direct access.
// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/**
 * Export and removal for com_abandonware's tables.
 *
 * The reporter of an abandonware report is identified in `#__jed_abandonware_reports` only: name,
 * email, organisation and a hash of the address the report came from. A report is matched by the
 * account (`reporter_user_id`) and by the account's email address, which also finds reports
 * imported from the legacy forms without an account. On removal the report stays - it is the
 * evidence a case rests on - and everything identifying the reporter is cleared. The determinations
 * are stated in {@see PrivacyDeterminations::ABANDONWARE}.
 *
 * com_abandonware is a separate component; when its tables are not installed there is nothing to
 * do, and nothing here fails.
 *
 * @since __DEPLOY_VERSION__
 */
final class AbandonwarePrivacyService
{
    /**
     * The reports table.
     *
     * @since __DEPLOY_VERSION__
     */
    public const REPORTS = '#__jed_abandonware_reports';

    /**
     * The cases table.
     *
     * @since __DEPLOY_VERSION__
     */
    public const CASES = '#__jed_abandonware_cases';

    /**
     * What an anonymised report keeps of its reporter: nothing.
     *
     * @var array<string, mixed>  Column => value; `null` writes SQL NULL.
     *
     * @since __DEPLOY_VERSION__
     */
    public const ANONYMISED_REPORTER = [
        'reporter_user_id'      => 0,
        'reporter_name'         => '',
        'reporter_email'        => '',
        'reporter_organisation' => '',
        'reporter_ip_hash'      => null,
        'created_by'            => 0,
    ];

    /**
     * Account columns on a case and the value each gets when it names the person.
     *
     * @var array<string, mixed>
     *
     * @since __DEPLOY_VERSION__
     */
    public const CASE_ACCOUNT_COLUMNS = [
        'created_by'   => 0,
        'modified_by'  => null,
        'assigned_to'  => null,
        'contact_by'   => null,
        'abandoned_by' => null,
        'resolved_by'  => null,
        'checked_out'  => null,
    ];

    /**
     * @param DatabaseInterface $db The database driver.
     *
     * @since __DEPLOY_VERSION__
     */
    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /**
     * The abandonware reports the person filed.
     *
     * @param int    $userId The subject of the request.
     * @param string $email  The account's email address; '' when unknown.
     *
     * @return array<string, array<int, array<string, mixed>>>  Domain name => rows.
     *
     * @since __DEPLOY_VERSION__
     */
    public function collect(int $userId, string $email = ''): array
    {
        if ($userId <= 0 || !$this->exists(self::REPORTS)) {
            return [];
        }

        $query = $this->db->getQuery(true)
            ->select('*')
            ->from($this->db->quoteName(self::REPORTS))
            ->order($this->db->quoteName('id') . ' ASC');

        $this->whereReporter($query, $userId, $email);

        $rows = $this->db->setQuery($query)->loadAssocList() ?: [];

        foreach ($rows as &$row) {
            // A binary hash does not survive the XML export; hex keeps it readable.
            if (isset($row['reporter_ip_hash']) && $row['reporter_ip_hash'] !== '') {
                $row['reporter_ip_hash'] = bin2hex((string) $row['reporter_ip_hash']);
            }
        }

        unset($row);

        return array_filter(['jed_abandonware_reports' => $rows]);
    }

    /**
     * Take the person out of com_abandonware's tables.
     *
     * @param int    $userId The subject of the request.
     * @param string $email  The account's email address; '' when unknown.
     *
     * @return array<string, int>  A tally per data set.
     *
     * @since __DEPLOY_VERSION__
     */
    public function remove(int $userId, string $email = ''): array
    {
        if ($userId <= 0) {
            return [];
        }

        $report = [];

        if ($this->exists(self::REPORTS)) {
            $query = $this->db->getQuery(true)
                ->update($this->db->quoteName(self::REPORTS));

            foreach (self::ANONYMISED_REPORTER as $column => $value) {
                $query->set($this->db->quoteName($column) . ' = ' . $this->literal($value));
            }

            $this->whereReporter($query, $userId, $email);
            $this->db->setQuery($query)->execute();

            $report['abandonware_reports_anonymised'] = $this->db->getAffectedRows();

            $report['abandonware_reports_scrubbed'] = $this->clearColumn(self::REPORTS, 'modified_by', null, $userId);
        }

        if ($this->exists(self::CASES)) {
            $touched = 0;

            foreach (self::CASE_ACCOUNT_COLUMNS as $column => $value) {
                $touched += $this->clearColumn(self::CASES, $column, $value, $userId);
            }

            $report['abandonware_cases_scrubbed'] = $touched;
        }

        return $report;
    }

    /**
     * Restrict a query to the reports filed by the person.
     *
     * @param \Joomla\Database\QueryInterface $query  The query.
     * @param int                             $userId The account.
     * @param string                          $email  The account's address, or ''.
     *
     * @return void
     *
     * @since __DEPLOY_VERSION__
     */
    private function whereReporter($query, int $userId, string $email): void
    {
        $email = trim($email);

        if ($email === '') {
            $query->where($this->db->quoteName('reporter_user_id') . ' = :reporter')
                ->bind(':reporter', $userId, ParameterType::INTEGER);

            return;
        }

        $query->where(
            '(' . $this->db->quoteName('reporter_user_id') . ' = :reporter'
            . ' OR ' . $this->db->quoteName('reporter_email') . ' = :reporterEmail)'
        )
            ->bind(':reporter', $userId, ParameterType::INTEGER)
            ->bind(':reporterEmail', $email);
    }

    /**
     * `UPDATE <table> SET <column> = <value> WHERE <column> = <user>`.
     *
     * @param string $table  The table.
     * @param string $column The account column.
     * @param mixed  $value  The replacement; `null` writes SQL NULL.
     * @param int    $userId The subject of the request.
     *
     * @return int
     *
     * @since __DEPLOY_VERSION__
     */
    private function clearColumn(string $table, string $column, mixed $value, int $userId): int
    {
        $query = $this->db->getQuery(true)
            ->update($this->db->quoteName($table))
            ->set($this->db->quoteName($column) . ' = ' . $this->literal($value))
            ->where($this->db->quoteName($column) . ' = :uid')
            ->bind(':uid', $userId, ParameterType::INTEGER);

        if ($column === 'checked_out') {
            $query->set($this->db->quoteName('checked_out_time') . ' = NULL');
        }

        $this->db->setQuery($query)->execute();

        return $this->db->getAffectedRows();
    }

    /**
     * A value as SQL.
     *
     * @param mixed $value The value.
     *
     * @return string
     *
     * @since __DEPLOY_VERSION__
     */
    private function literal(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        return \is_int($value) ? (string) $value : $this->db->quote((string) $value);
    }

    /**
     * Whether a table is installed.
     *
     * @param string $table The table, with the `#__` prefix.
     *
     * @return bool
     *
     * @since __DEPLOY_VERSION__
     */
    private function exists(string $table): bool
    {
        return \in_array($this->db->replacePrefix($table), $this->db->getTableList(), true);
    }
}
