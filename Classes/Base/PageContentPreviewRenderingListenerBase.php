<?php

declare(strict_types=1);

namespace JambageCom\Div2007\Base;

/***************************************************************
 *  Copyright notice
 *
 *  (c) 2008-2026 Franz Holzinger <franz@ttproducts.de>
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://gnu.org.
 *  A copy is found in the textfile GPL.txt and important notices to the license
 *  from the author is found in LICENSE.txt distributed with these scripts.
 *
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 ***************************************************************/

use JambageCom\Div2007\Utility\FlexformUtility;
use TYPO3\CMS\Backend\View\Event\PageContentPreviewRenderingEvent;
use TYPO3\CMS\Core\Domain\Exception\RecordPropertyNotFoundException;
use TYPO3\CMS\Core\Domain\FlexFormFieldValues;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\SingletonInterface;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Part of the div2007 (Static Methods for Extensions End of 2007) extension.
 *
 * Generic event listener base for backend page module preview rendering.
 *
 * @author     Franz Holzinger <franz@ttproducts.de>
 * @maintainer Franz Holzinger <franz@ttproducts.de>
 */
class PageContentPreviewRenderingListenerBase implements SingletonInterface
{
    public string $extensionKey = ''; // extension key must be overridden

    /**
     * Optional list of explicit CType / list_type identifiers handled by the subclass.
     * If empty, any CType or list_type matching $extensionKey or starting with "{$extensionKey}_" is matched.
     *
     * @var list<string>
     */
    protected array $allowedTypes = [];

    protected string $flexFormFieldName = 'display_mode';

    /**
     * Optional LLL prefix (e.g. 'LLL:EXT:my_ext/Resources/Private/Language/locallang.xlf:').
     */
    protected string $labelPrefix = '';

    /**
     * Optional LLL key with %s placeholder for the configured value (e.g. 'cms_layout.style').
     * Falls back to 'CODE: %s' when empty.
     */
    protected string $configuredLabelKey = '';

    /**
     * Optional LLL key shown when the FlexForm field is empty (e.g. 'cms_layout.not_configured').
     */
    protected string $notConfiguredLabelKey = '';

    public function __invoke(PageContentPreviewRenderingEvent $event): void
    {
        if ($event->getTable() !== 'tt_content') {
            return;
        }

        $content = $event->getPreviewContent();
        $record = $event->getRecord();
        $pageContext = $event->getPageLayoutContext();
        $pageRecord = $pageContext->getPageRecord();

        $codes = null;
        if (is_array($record)) {
            $codes = $this->pmDrawItem($record, $pageRecord);
        } elseif ($record instanceof RecordInterface) {
            $codes = $this->pluginDrawItem($record, $pageRecord);
        }

        if ($codes !== null && $codes !== '') {
            $event->setPreviewContent($content . $codes);
        }
    }

    /**
     * Draw the item in the page module (TYPO3 v13/v14 RecordInterface).
     *
     * @param array<string, mixed> $pageRecord
     */
    public function pluginDrawItem(
        RecordInterface $record,
        array $pageRecord
    ): ?string {
        $extensionKey = $this->extensionKey;
        if (
            $extensionKey === ''
            || !ExtensionManagementUtility::isLoaded($extensionKey)
            || !in_array((int)($pageRecord['doktype'] ?? 0), [1, 2, 5], true)
            || !$this->isMatchingRecord($record, $extensionKey)
        ) {
            return null;
        }

        $flexForm = null;
        try {
            if ($record->has('pi_flexform')) {
                $flexForm = $record->get('pi_flexform');
            }
        } catch (RecordPropertyNotFoundException) {
            return null;
        }

        $value = $this->extractFlexFormValue($flexForm, $extensionKey, $this->flexFormFieldName);

        return $this->formatPreviewOutput($value);
    }

    /**
     * Draw the item in the page module (legacy array record).
     *
     * @param array<string, mixed> $record
     * @param array<string, mixed> $pageRecord
     */
    public function pmDrawItem(array $record, array $pageRecord): ?string
    {
        $extensionKey = $this->extensionKey;
        if (
            $extensionKey === ''
            || !ExtensionManagementUtility::isLoaded($extensionKey)
            || !in_array((int)($pageRecord['doktype'] ?? 0), [1, 2, 5], true)
            || !$this->isMatchingRecord($record, $extensionKey)
        ) {
            return null;
        }

        $flexForm = $record['pi_flexform'] ?? '';
        $value = $this->extractFlexFormValue($flexForm, $extensionKey, $this->flexFormFieldName);

        return $this->formatPreviewOutput($value);
    }

    protected function formatPreviewOutput(string $value): ?string
    {
        /** @var LanguageService|null $lang */
        $lang = $GLOBALS['LANG'] ?? null;

        if ($value === '') {
            if ($this->notConfiguredLabelKey === '') {
                return null;
            }
            $label = $this->translateLabel($lang, $this->notConfiguredLabelKey);
            $preview = $label !== '' ? $label . '<br/>' : '';
        } elseif ($this->configuredLabelKey !== '') {
            $label = $this->translateLabel($lang, $this->configuredLabelKey);
            $escapedValue = '<strong>' . htmlspecialchars($value, ENT_QUOTES | ENT_HTML5) . '</strong><br/>';
            $preview = $label !== '' ? sprintf($label, $escapedValue) : $escapedValue;
        } else {
            return 'CODE: ' . $value;
        }

        if ($preview === '') {
            return null;
        }

        if (
            ExtensionManagementUtility::isLoaded('templavoilaplus')
            || ExtensionManagementUtility::isLoaded('templavoila')
        ) {
            $preview = strip_tags($preview);
        }

        return $preview;
    }

    protected function translateLabel(?LanguageService $lang, string $key): string
    {
        $reference = str_starts_with($key, 'LLL:') ? $key : $this->labelPrefix . $key;
        return $lang?->sL($reference) ?? '';
    }

    /**
     * Checks generically whether the content record belongs to $extensionKey (via CType or list_type).
     *
     * @param RecordInterface|array<string, mixed> $record
     */
    protected function isMatchingRecord(RecordInterface|array $record, string $extensionKey): bool
    {
        $cType = $this->getRecordFieldString($record, 'CType');
        $listType = $this->getRecordFieldString($record, 'list_type');

        if ($this->allowedTypes !== []) {
            return in_array($cType, $this->allowedTypes, true)
                || ($cType === 'list' && in_array($listType, $this->allowedTypes, true));
        }

        $prefix = $extensionKey . '_';
        if ($cType !== '' && ($cType === $extensionKey || str_starts_with($cType, $prefix))) {
            return true;
        }

        return $cType === 'list'
            && $listType !== ''
            && ($listType === $extensionKey || str_starts_with($listType, $prefix));
    }

    /**
     * @param RecordInterface|array<string, mixed> $record
     */
    protected function getRecordFieldString(RecordInterface|array $record, string $fieldName): string
    {
        if (is_array($record)) {
            return (string)($record[$fieldName] ?? '');
        }

        try {
            if ($record->has($fieldName)) {
                return (string)$record->get($fieldName);
            }
        } catch (RecordPropertyNotFoundException) {
            return '';
        }

        return '';
    }

    protected function extractFlexFormValue(mixed $flexForm, string $extensionKey, string $fieldName): string
    {
        if ($flexForm instanceof FlexFormFieldValues) {
            $values = $flexForm->toArray();
            if (isset($values[$fieldName]) && !is_array($values[$fieldName])) {
                return (string)$values[$fieldName];
            }
            foreach ($values as $sheetValues) {
                if (is_array($sheetValues) && isset($sheetValues[$fieldName]) && !is_array($sheetValues[$fieldName])) {
                    return (string)$sheetValues[$fieldName];
                }
            }
            return '';
        }

        if (is_string($flexForm) && $flexForm !== '') {
            FlexformUtility::load($flexForm, $extensionKey);
            return (string)FlexformUtility::get($extensionKey, $fieldName);
        }

        return '';
    }
}
