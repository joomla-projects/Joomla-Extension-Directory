<?php

/**
 * @package    Jed\Component\Jed\Administrator\Traits
 * @subpackage
 *
 * @copyright (C) 2006-2026 Open Source Matters, Inc. <https://www.joomla.org>
 * @license   GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Jed\Component\Jed\Administrator\Traits;

use Jed\Component\Jed\Administrator\Access\JedAccessHelper;
use Jed\Component\Jed\Administrator\MediaHandling\ImagePipeline;
use Jed\Component\Jed\Administrator\Organisation\MembershipState;
use Jed\Component\Jed\Administrator\Organisation\OrganisationAccess;
use Jed\Component\Jed\Administrator\Organisation\OrganisationService;
use Jed\Component\Jed\Administrator\MediaHandling\ImageSize;
use Jed\Component\Jed\Site\Service\Category;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\MailTemplate;
use Joomla\CMS\User\UserFactoryInterface;
use Joomla\Database\ParameterType;
use Joomla\Event\Event;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\Path;
use Throwable;

/**
 * Utilities for working with extensions and extension categories
 *
 * @since 4.0.0
 */
trait ExtensionUtilities
{
    /**
     * Filename extensions accepted for an uploaded extension package.
     *
     * @since 4.0.0
     */
    private const PACKAGE_EXTENSIONS = ['zip', 'tar', 'gz', 'tgz', 'bz2'];

    private $catService;

    /**
     * Decode the "checkboxes" columns (`extension_types`, `joomla_versions`) on a freshly
     * loaded item back into arrays.
     *
     * ExtensionTable/ExtensionHistoryTable::$_jsonEncode stores these as JSON
     * (`["com","mod"]`) on save, but Table::load() does not decode them back - the
     * checkboxes form field needs an array to know which boxes to check
     * (`in_array($option->value, (array) $this->value)`), and a raw JSON string counts
     * as one non-matching element.
     *
     * Tolerant of non-JSON data for the same reason JedHelper::splitStoredList() is:
     * legacy rows imported from JED3 are not reliably valid JSON.
     *
     * @param object $item The item as loaded from the table (getItem()'s return value).
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function decodeCheckboxColumns(object $item): void
    {
        foreach (['extension_types', 'joomla_versions'] as $field) {
            if (!isset($item->$field) || \is_array($item->$field)) {
                continue;
            }

            $decoded = json_decode((string) $item->$field, true);

            $item->$field = \is_array($decoded)
                ? $decoded
                : array_values(array_filter(explode(',', (string) $item->$field), static fn ($v) => $v !== ''));
        }
    }

    /**
     * Gets current extension category and hierarchy of parents as string
     *
     * @param int $category_id
     *
     * @return string
     *
     * @since 4.0.0
     */
    public function getCategoryHierarchy(int $category_id): string
    {
        return LayoutHelper::render(
            'category.hierarchy',
            [
            'categories' => $this->getCategoryHierarchyStack($category_id),
            ]
        );
    }

    /**
     * Get a stack of Category tables with the hierarchy leading to the target category (ordered root towards leaf node)
     *
     * @param int $catId The category ID to search for
     *
     * @return array
     *
     * @since 4.0.0
     */
    public function getCategoryHierarchyStack(int $catId): array
    {
        $stack      = [];

        if (!$this->catService) {
            $this->catService = new Category();
        }

        $rootNode   = $this->catService->get('root');
        $cat        = $this->catService->get($catId);

        do {
            if ($cat === null) {
                return $stack;
            }

            array_unshift($stack, $cat);

            $cat = $cat->getParent();
        } while ($cat !== null && $cat->id != $rootNode->id);

        return $stack;
    }

    /**
     * Get the Developer Name from the user's "developer_name" custom field
     *
     * @since 4.0.0
     */
    public function getDeveloperName(int $uid): string
    {
        $db      = $this->getDatabase();
        $context = 'com_users.user';
        $name    = 'developer_name';
        $itemId  = (string) $uid;

        $query = $db->getQuery(true)
            ->select($db->quoteName('v.value'))
            ->from($db->quoteName('#__fields', 'f'))
            ->innerJoin($db->quoteName('#__fields_values', 'v'), $db->quoteName('v.field_id') . ' = ' . $db->quoteName('f.id'))
            ->where($db->quoteName('f.context') . ' = :context')
            ->where($db->quoteName('f.name') . ' = :name')
            ->where($db->quoteName('v.item_id') . ' = :uid')
            ->bind(':context', $context)
            ->bind(':name', $name)
            ->bind(':uid', $itemId, ParameterType::STRING);

        return (string) $db->setQuery($query)->loadResult();
    }

    /**
     * Point #__jed_extensions.entry_version at the history entry that represents the extension's
     * current state.
     *
     * @param int $extensionId The extension PK in #__jed_extensions.
     * @param int $historyId   The #__jed_extensions_history PK to point at.
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function updateEntryVersion(int $extensionId, int $historyId): void
    {
        $db = $this->getDatabase();

        $db->setQuery(
            $db->getQuery(true)
                ->update($db->quoteName('#__jed_extensions'))
                ->set($db->quoteName('entry_version') . ' = :historyId')
                ->where($db->quoteName('id') . ' = :eid')
                ->bind(':historyId', $historyId, ParameterType::INTEGER)
                ->bind(':eid', $extensionId, ParameterType::INTEGER)
        )->execute();
    }

    /**
     * The submitted primary and additional categories, checked against the published com_jed
     * categories.
     *
     * The form's category lists only offer those, but they do not validate what is posted, and
     * the ids end up in the live category map and in `catid`. A primary category that is not a
     * published com_jed category is refused; additional ones that are not are dropped.
     *
     * @param array $data The validated form data.
     *
     * @return array  The data with `catid` and `categories` checked.
     *
     * @throws \RuntimeException  When the primary category is not allowed.
     *
     * @since __DEPLOY_VERSION__
     */
    private function withPublishedCategories(array $data): array
    {
        $posted = array_merge([(int) ($data['catid'] ?? 0)], (array) ($data['categories'] ?? []));
        $ids    = array_values(array_filter(array_map('intval', $posted), static fn (int $id): bool => $id > 0));
        $db     = $this->getDatabase();

        $allowed = [];

        if ($ids !== []) {
            $query = $db->getQuery(true)
                ->select($db->quoteName('id'))
                ->from($db->quoteName('#__categories'))
                ->where($db->quoteName('extension') . ' = ' . $db->quote('com_jed'))
                ->where($db->quoteName('published') . ' = 1')
                ->whereIn($db->quoteName('id'), $ids);

            $allowed = array_map('intval', $db->setQuery($query)->loadColumn() ?: []);
        }

        $catid = (int) ($data['catid'] ?? 0);

        if (!\in_array($catid, $allowed, true)) {
            throw new \RuntimeException(Text::_('COM_JED_EXTENSION_ERROR_CATEGORY_INVALID'), 400);
        }

        $data['catid']      = $catid;
        $data['categories'] = self::allowedCategoryIds((array) ($data['categories'] ?? []), $allowed);

        return $data;
    }

    /**
     * The posted category ids that are in the allowed list: integers, once each, in posted order.
     *
     * @param array           $posted  What the form sent.
     * @param array<int, int> $allowed The published com_jed category ids.
     *
     * @return array<int, int>
     *
     * @since __DEPLOY_VERSION__
     */
    public static function allowedCategoryIds(array $posted, array $allowed): array
    {
        $kept = [];

        foreach ($posted as $id) {
            $id = (int) $id;

            if ($id > 0 && \in_array($id, $allowed, true) && !\in_array($id, $kept, true)) {
                $kept[] = $id;
            }
        }

        return $kept;
    }

    /**
     * Store the selected categories for an extension into #__jed_extensions_category_map.
     *
     * @param int   $extensionId The extension ID to save the categories for
     * @param array $categoryIds The category IDs to store
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function storeCategories(int $extensionId, array $categoryIds): void
    {
        $db = $this->getDatabase();

        $query = $db->getQuery(true)->delete($db->quoteName('#__jed_extensions_category_map'))->where($db->quoteName('extension_id') . ' = ' . $extensionId);
        $db->setQuery($query)->execute();

        $categoryIds = array_filter(array_map('intval', $categoryIds));

        if (empty($categoryIds)) {
            return;
        }

        $query->clear()->insert($db->quoteName('#__jed_extensions_category_map'))->columns(
            $db->quoteName(
                [
                    'extension_id',
                    'catid',
                ]
            )
        );

        array_walk(
            $categoryIds,
            static function ($categoryId) use (&$query, $extensionId) {
                $query->values($extensionId . ',' . $categoryId);
            }
        );

        $db->setQuery($query)->execute();
    }

    /**
     * The organisation a **new** listing is submitted for (PRD-09 R12).
     *
     * Replaces the per-listing maintainer list this trait used to store: who may look after a
     * listing is now the membership of the organisation that owns it. The submitter must be an
     * active member of the organisation they pick; somebody with no organisation gets their
     * personal one (created when needed). The choice is checked here, against the database, so a
     * posted organisation id the submitter does not belong to is refused rather than trusted.
     *
     * @param int $requested   The organisation id from the form, or 0.
     * @param int $submitterId The submitting user.
     *
     * @return int  The organisation id to use.
     *
     * @throws \RuntimeException  The submitter is not an active member of the requested one.
     *
     * @since 4.1.0
     */
    private function organisationForNewListing(int $requested, int $submitterId): int
    {
        $organisations = new OrganisationService($this->getDatabase());

        if ($requested > 0) {
            if (!OrganisationAccess::isMember($requested, $submitterId)) {
                throw new \RuntimeException(Text::_('COM_JED_ORGANISATION_ERROR_NOT_MEMBER'));
            }

            return $requested;
        }

        $memberOf = $organisations->organisationsOf($submitterId, [MembershipState::ACTIVE]);
        $usable   = array_values(array_filter($memberOf, static fn (object $o): bool => (int) $o->state === 1));

        if (\count($usable) === 1) {
            return (int) $usable[0]->id;
        }

        if (\count($usable) > 1) {
            // Several organisations and no choice made: refuse rather than guess whose it is.
            throw new \RuntimeException(Text::_('COM_JED_ORGANISATION_ERROR_CHOOSE'));
        }

        return (int) $organisations->personalOrganisationFor($submitterId);
    }

    /**
     * Apply the Joomla tags picked on the extension form to the live #__jed_extensions row.
     *
     * Like categories, tags are treated as live metadata rather than part of the
     * pending review: they're written straight to the live extension record's Joomla tag mapping
     * on every save, regardless of the history/approval workflow that gates the rest of the
     * extension's content. The actual tag mapping (#__contentitem_tag_map) is handled by core's
     * "Taggable" behaviour plugin, triggered by ExtensionTable::store() below - see
     * ExtensionTable's TaggableTableInterface and the "com_jed.extension" row script.php ensures
     * exists in #__content_types.
     *
     * @param int   $extensionId The extension PK in #__jed_extensions.
     * @param array $tags        The tag ids (and/or "#new#..." labels for new tags) from the form.
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function storeTags(int $extensionId, array $tags): void
    {
        $table = Factory::getApplication()->bootComponent('com_jed')
            ->getMVCFactory()->createTable('Extension', 'Administrator');
        $table->setUseExceptions(true);

        if (!$table->load($extensionId)) {
            return;
        }

        $table->newTags = $tags;
        $table->store();
    }

    /**
     * Confirm a submission or an update to the developer, and open the door for the Quick Check.
     *
     * Two things happen here that did not happen before:
     *
     *  - The `com_jed.listing_submission_received` / `com_jed.listing_update_received` templates
     *    have existed since the JED3 import and nothing ever sent them. A developer got the
     *    generic ticket confirmation and nothing that named their listing.
     *  - `onJedListingSubmitted` is dispatched with the extension and the revision just written.
     *    That is the attachment point `P2-03` needs: a plugin can run the Quick Check against the
     *    pending revision and hang findings off it without this workflow having to know that the
     *    Quick Check exists. Listeners must not throw - failures here are logged, and a listing
     *    is never lost because a checker misbehaved.
     *
     * @param int  $extensionId The extension id.
     * @param int  $historyId   The revision just written, 0 when unknown.
     * @param bool $isUpdate    False for a first submission, true for an edit.
     *
     * @return void
     *
     * @since 4.0.0
     */
    /**
     * Promote a submission straight to live when its owner is trusted.
     *
     * The trusted status from 7.1, wired into the `P1-02` moderation gate. This is not a
     * convenience: at ~4,800 listings with continuous updates, "a known developer is approved
     * automatically" is the difference between a moderation queue somebody can work through and
     * one nobody can.
     *
     * An automatic approval is still an approval - it goes through `ExtensionModel::approve()`
     * like any other, so it writes `approved`, `approved_time` and `approved_by`, records the
     * verdict on the revision, and sends the developer the same mail. `approved_by` is the owner
     * rather than a moderator, which together with the revision is how anyone finds out later
     * that no person looked at it. `P1-22` will add the log line when it exists.
     *
     * @param int $extensionId The extension.
     * @param int $ownerId     Whose trust decides.
     *
     * @return bool  Whether it was approved automatically.
     *
     * @since 4.0.0
     */
    private function autoApproveIfTrusted(int $extensionId, int $ownerId): bool
    {
        if (!JedAccessHelper::isTrusted($ownerId)) {
            return false;
        }

        try {
            /** @var \Jed\Component\Jed\Administrator\Model\ExtensionModel $model */
            $model = Factory::getApplication()->bootComponent('com_jed')
                ->getMVCFactory()->createModel('Extension', 'Administrator');

            $pending = $model->getPendingHistoryId($extensionId);

            if ($pending === 0) {
                return false;
            }

            $model->approve($extensionId, $pending);

            return true;
        } catch (Throwable $e) {
            // A failure here must leave the submission in the queue rather than lose it: not
            // being auto-approved is a delay, and the moderator sees it as normal work.
            Log::add(
                sprintf('com_jed: auto-approval of extension %d failed: %s', $extensionId, $e->getMessage()),
                Log::WARNING,
                'com_jed'
            );

            return false;
        }
    }

    private function notifyListingSubmitted(int $extensionId, int $historyId, bool $isUpdate): void
    {
        $app = Factory::getApplication();

        try {
            $db      = $this->getDatabase();
            $listing = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName(['name', 'owner']))
                    ->from($db->quoteName('#__jed_extensions'))
                    ->where($db->quoteName('id') . ' = :id')
                    ->bind(':id', $extensionId, ParameterType::INTEGER)
            )->loadAssoc();

            if ($listing !== null && (int) $listing['owner'] > 0) {
                $owner = Factory::getContainer()->get(UserFactoryInterface::class)
                    ->loadUserById((int) $listing['owner']);

                if (!empty($owner->email)) {
                    $mailer = new MailTemplate(
                        $isUpdate ? 'com_jed.listing_update_received' : 'com_jed.listing_submission_received',
                        $app->getLanguage()->getTag()
                    );
                    $mailer->addTemplateData([
                        'EXTENSIONNAME' => (string) $listing['name'],
                        'SITENAME'      => (string) $app->get('sitename'),
                    ]);
                    $mailer->addRecipient($owner->email, $owner->name);
                    $mailer->send();
                }
            }
        } catch (Throwable $e) {
            Log::add(
                sprintf('com_jed: could not confirm submission of extension %d: %s', $extensionId, $e->getMessage()),
                Log::WARNING,
                'com_jed'
            );
        }

        try {
            // The model's own dispatcher, not Application::triggerEvent()/getDispatcher() - both
            // of those are on the Joomla 3 compatibility interface, deprecated for removal in 7.0.
            $this->getDispatcher()->dispatch(
                'onJedListingSubmitted',
                new Event('onJedListingSubmitted', [
                    'extensionId' => $extensionId,
                    'historyId'   => $historyId,
                    'isUpdate'    => $isUpdate,
                ])
            );
        } catch (Throwable $e) {
            Log::add(
                sprintf('com_jed: onJedListingSubmitted listener failed for extension %d: %s', $extensionId, $e->getMessage()),
                Log::WARNING,
                'com_jed'
            );
        }
    }

    /**
     * Delete extension images/files that were marked for removal on the edit form.
     *
     * The stored files go with the rows. Leaving them behind was not merely untidy: an image
     * removed from a listing stayed readable at its URL forever, which is the wrong answer for
     * a screenshot a developer took down on purpose.
     *
     * @param int    $extensionId The extension ID the rows must belong to
     * @param array  $ids         The primary keys to delete
     * @param string $table       The table to delete from (#__jed_extensions_images or _files)
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function deleteMarkedUploads(int $extensionId, array $ids, string $table): void
    {
        $ids = array_filter(array_map('intval', $ids));

        if (empty($ids)) {
            return;
        }

        $db     = $this->getDatabase();
        $column = $table === '#__jed_extensions_images' ? 'filename' : 'file';

        $paths = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName($column))
                ->from($db->quoteName($table))
                ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
                ->where($db->quoteName('id') . ' IN (' . implode(',', $ids) . ')')
        )->loadColumn();

        $query = $db->getQuery(true)
            ->delete($db->quoteName($table))
            ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
            ->where($db->quoteName('id') . ' IN (' . implode(',', $ids) . ')');

        $db->setQuery($query)->execute();

        $this->deleteStoredUploads((array) $paths, $table === '#__jed_extensions_images');
    }

    /**
     * Remove stored upload files from disk.
     *
     * Only paths this installation owns are touched - a bare JED3 filename refers to a file on
     * the legacy CDN that is not ours to delete, and ImagePipeline refuses it for that reason.
     *
     * @param string[] $paths    Stored paths below the site root.
     * @param bool     $isImage  Whether the paths are images, which also have variants on disk.
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function deleteStoredUploads(array $paths, bool $isImage): void
    {
        $pipeline = new ImagePipeline();

        foreach ($paths as $path) {
            $path = (string) $path;

            if ($path === '' || !str_contains($path, '/')) {
                continue;
            }

            if ($isImage) {
                $pipeline->delete($path);

                continue;
            }

            $absolute = Path::clean(JPATH_ROOT . '/' . ltrim($path, '/\\'));

            if (str_starts_with($absolute, Path::clean(JPATH_ROOT)) && is_file($absolute)) {
                @unlink($absolute);
            }
        }
    }

    /**
     * Delete every stored image and package of an extension, rows and files.
     *
     * This is the hard deletion, for the privacy removal in `P1-18`. It is deliberately not
     * wired to the soft delete in `P1-01`: a soft-deleted listing is still readable in the
     * backend, and a backend record whose screenshots 404 is a worse record.
     *
     * @param int $extensionId The extension ID.
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function purgeExtensionUploads(int $extensionId): void
    {
        $db = $this->getDatabase();

        foreach (['#__jed_extensions_images' => 'filename', '#__jed_extensions_files' => 'file'] as $table => $column) {
            $paths = $db->setQuery(
                $db->getQuery(true)
                    ->select($db->quoteName($column))
                    ->from($db->quoteName($table))
                    ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
            )->loadColumn();

            $db->setQuery(
                $db->getQuery(true)
                    ->delete($db->quoteName($table))
                    ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
            )->execute();

            $this->deleteStoredUploads((array) $paths, $table === '#__jed_extensions_images');
        }

        $directory = Path::clean(JPATH_ROOT . '/images/jed_extensions/' . $extensionId);

        if (Folder::exists($directory)) {
            Folder::delete($directory);
        }
    }

    /**
     * Move newly uploaded images into place and insert them into #__jed_extensions_images.
     *
     * @param int   $extensionId The extension ID
     * @param array $rows        The "images" subform rows, keyed by subform row group (e.g. "images0")
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function storeUploadedImages(int $extensionId, array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $files  = (array) Factory::getApplication()->getInput()->files->get('jform', [], 'raw');
        $db     = $this->getDatabase();
        $userId = (int) Factory::getApplication()->getIdentity()->id;

        // New screenshots go after the existing ones, in the order of the form's rows.
        $ordering = (int) $db->setQuery(
            $db->getQuery(true)
                ->select('MAX(' . $db->quoteName('ordering') . ')')
                ->from($db->quoteName('#__jed_extensions_images'))
                ->where($db->quoteName('extension_id') . ' = ' . $extensionId)
        )->loadResult();

        foreach ($rows as $rowKey => $row) {
            $upload = $this->extractUploadedFile($files, 'images', (string) $rowKey, 'filename');

            if ($upload === null) {
                continue;
            }

            $storedName = $this->moveUploadedExtensionImage($upload, $extensionId);

            if ($storedName === null) {
                continue;
            }

            $insert = $db->getQuery(true)
                ->insert($db->quoteName('#__jed_extensions_images'))
                ->columns($db->quoteName(['extension_id', 'filename', 'state', 'ordering', 'created_by', 'modified_by']))
                ->values(
                    implode(
                        ', ',
                        [
                            $extensionId,
                            $db->quote($storedName),
                            (int) ($row['state'] ?? 1),
                            ++$ordering,
                            $userId,
                            $userId,
                        ]
                    )
                );

            $db->setQuery($insert)->execute();
        }
    }

    /**
     * Store the listing image uploaded with the form, if any.
     *
     * @param int    $extensionId The extension ID
     * @param string $current     The image stored so far, kept when nothing usable was uploaded
     *
     * @return string The image to store
     *
     * @since 4.0.0
     */
    private function storeUploadedLogo(int $extensionId, string $current): string
    {
        $files  = (array) Factory::getApplication()->getInput()->files->get('jform', [], 'raw');
        $upload = $this->extractUpload($files['logo'] ?? null);

        if ($upload === null) {
            return $current;
        }

        return $this->moveUploadedExtensionImage($upload, $extensionId) ?? $current;
    }

    /**
     * Move newly uploaded files into place and insert them into #__jed_extensions_files.
     *
     * @param int   $extensionId The extension ID
     * @param array $rows        The "files" subform rows, keyed by subform row group (e.g. "files0")
     *
     * @return void
     *
     * @since 4.0.0
     */
    private function storeUploadedFiles(int $extensionId, array $rows): void
    {
        if (empty($rows)) {
            return;
        }

        $files  = (array) Factory::getApplication()->getInput()->files->get('jform', [], 'raw');
        $db     = $this->getDatabase();
        $userId = (int) Factory::getApplication()->getIdentity()->id;

        foreach ($rows as $rowKey => $row) {
            $upload = $this->extractUploadedFile($files, 'files', (string) $rowKey, 'file');

            if ($upload === null) {
                continue;
            }

            $storedName = $this->moveUploadedExtensionPackage($upload, $extensionId);

            if ($storedName === null) {
                continue;
            }

            $insert = $db->getQuery(true)
                ->insert($db->quoteName('#__jed_extensions_files'))
                ->columns($db->quoteName(['extension_id', 'file', 'originalFile', 'meta', 'created_by']))
                ->values(
                    implode(
                        ', ',
                        [
                            $extensionId,
                            $db->quote($storedName),
                            $db->quote($upload['name']),
                            $db->quote(''),
                            $userId,
                        ]
                    )
                );

            $db->setQuery($insert)->execute();
        }
    }

    /**
     * Pull a single uploaded file's info out of the request for a subform field,
     * e.g. jform[images][images3][filename].
     *
     * Input::files->get() does not hand back the PHP $_FILES layout. $_FILES groups by property
     * first and by field path second - $_FILES['jform']['error']['images']['images3']['filename']
     * - while Joomla's Files input decodes that into one array per file, keyed by the field path:
     * $files['images']['images3']['filename']['error']. Reading it the $_FILES way finds nothing,
     * always, which is why no image or package upload has ever been stored.
     *
     * @param array  $files   The decoded structure from Input::files->get('jform', [], 'raw')
     * @param string $subform The subform field name (e.g. "images")
     * @param string $rowKey  The subform row group name (e.g. "images3")
     * @param string $field   The inner file field name (e.g. "filename")
     *
     * @return array|null Array with name/tmp_name/size, or null if no file was uploaded there
     *
     * @since 4.0.0
     */
    private function extractUploadedFile(array $files, string $subform, string $rowKey, string $field): ?array
    {
        return $this->extractUpload($files[$subform][$rowKey][$field] ?? null);
    }

    /**
     * One entry of the request's files, when PHP received it whole; null otherwise.
     *
     * @param mixed $upload The entry, with name/tmp_name/size/error.
     *
     * @return array|null Array with name/tmp_name/size, or null
     *
     * @since 4.0.0
     */
    private function extractUpload(mixed $upload): ?array
    {
        if (!\is_array($upload) || (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        $tmpName = (string) ($upload['tmp_name'] ?? '');

        // The provenance gate. Everything downstream treats tmp_name as a path it may read and
        // re-encode, so this is the one place that has to establish PHP put the file there.
        // Joomla's Files input applies no safety check of its own, filter argument or not.
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            return null;
        }

        return [
            'name'     => (string) ($upload['name'] ?? ''),
            'tmp_name' => $tmpName,
            'size'     => (int) ($upload['size'] ?? 0),
        ];
    }

    /**
     * Store an uploaded image for an extension, with every variant.
     *
     * The name the browser sent is used for nothing but the log: the stored name is derived
     * from the extension id and a timestamp, and the extension comes from the detected image
     * type. That closes the hole the previous version left open - it kept the client's
     * extension, so a PHP script uploaded as "shell.php" landed executable under the web root.
     *
     * @param array  $upload      Array with name/tmp_name/size (see extractUploadedFile())
     * @param int    $extensionId The extension ID the file belongs to
     *
     * @return string|null The stored path below the site root, or null when the upload was rejected
     *
     * @since 4.0.0
     */
    private function moveUploadedExtensionImage(array $upload, int $extensionId): ?string
    {
        if (empty($upload['tmp_name']) || empty($upload['name']) || $upload['size'] <= 0) {
            return null;
        }

        $relativeDirectory = 'images/jed_extensions/' . $extensionId . '/images';

        try {
            $filename = (new ImagePipeline())->store(
                $upload,
                JPATH_ROOT . '/' . $relativeDirectory,
                time() . '-' . bin2hex(random_bytes(4))
            );
        } catch (Throwable $e) {
            // One unusable screenshot must not throw away the rest of the developer's edit,
            // so the row is skipped and the reason is shown rather than swallowed.
            Factory::getApplication()->enqueueMessage($e->getMessage(), 'warning');

            return null;
        }

        return $relativeDirectory . '/' . $filename;
    }

    /**
     * Store an uploaded extension package for an extension.
     *
     * Packages are not images and do not go through ImagePipeline, but they land in the same
     * web-readable tree, so the extension is checked against an allowlist rather than taken
     * from the upload. Anything else is refused.
     *
     * @param array $upload      Array with name/tmp_name/size (see extractUploadedFile())
     * @param int   $extensionId The extension ID the file belongs to
     *
     * @return string|null The stored path below the site root, or null when the upload was rejected
     *
     * @since 4.0.0
     */
    private function moveUploadedExtensionPackage(array $upload, int $extensionId): ?string
    {
        if (empty($upload['tmp_name']) || empty($upload['name']) || $upload['size'] <= 0) {
            return null;
        }

        $extension = strtolower(pathinfo((string) $upload['name'], PATHINFO_EXTENSION));

        if (!\in_array($extension, self::PACKAGE_EXTENSIONS, true)) {
            Factory::getApplication()->enqueueMessage(
                Text::sprintf(
                    'COM_JED_FILE_ERROR_NOT_A_PACKAGE',
                    htmlspecialchars((string) $upload['name'], ENT_QUOTES, 'UTF-8'),
                    implode(', ', self::PACKAGE_EXTENSIONS)
                ),
                'warning'
            );

            return null;
        }

        $relativeDirectory = 'images/jed_extensions/' . $extensionId . '/files';
        $directory         = JPATH_ROOT . '/' . $relativeDirectory;

        if (!Folder::exists($directory) && !Folder::create($directory)) {
            return null;
        }

        $target = Path::clean($directory . '/' . time() . '-' . bin2hex(random_bytes(4)) . '.' . $extension);

        if (!File::upload($upload['tmp_name'], $target)) {
            return null;
        }

        return $relativeDirectory . '/' . basename($target);
    }
}
