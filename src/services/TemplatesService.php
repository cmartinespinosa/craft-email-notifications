<?php

namespace furbo\craftemailnotifications\services;

use Craft;
use craft\base\Component;
use furbo\craftemailnotifications\records\TemplateContentRecord;
use furbo\craftemailnotifications\records\TemplateRecord;
use yii\db\Exception;

class TemplatesService extends Component
{
    /**
     * Returns the languages actually in use by at least one site, keyed by
     * locale ID, mapped to a human-readable label. Mirrors how Craft's own
     * System Messages editor only lists locales used by one or more sites.
     *
     * @return array<string, string>
     */
    public function getSiteLanguages(): array
    {
        $languages = [];

        foreach (Craft::$app->getSites()->getAllSites() as $site) {
            if (!isset($languages[$site->language])) {
                $languages[$site->language] = $this->languageLabel($site->language);
            }
        }

        return $languages;
    }

    private function languageLabel(string $language): string
    {
        try {
            $displayName = \Locale::getDisplayName($language, Craft::$app->language);
            return $displayName !== $language ? "$displayName ($language)" : $language;
        } catch (\Throwable) {
            return $language;
        }
    }

    /**
     * @return TemplateRecord[]
     */
    public function getAllTemplates(): array
    {
        return TemplateRecord::find()
            ->with('content')
            ->orderBy(['name' => SORT_ASC])
            ->all();
    }

    public function getTemplateById(int $id): ?TemplateRecord
    {
        /** @var TemplateRecord|null $template */
        $template = TemplateRecord::find()->where(['id' => $id])->with('content')->one();
        return $template;
    }

    public function getTemplateByHandle(string $handle): ?TemplateRecord
    {
        /** @var TemplateRecord|null $template */
        $template = TemplateRecord::find()->where(['handle' => $handle])->with('content')->one();
        return $template;
    }

    /**
     * @param TemplateRecord $template
     * @param array<string, array{subject: string, body: string}> $contentByLanguage
     * @throws Exception
     */
    public function saveTemplate(TemplateRecord $template, array $contentByLanguage): bool
    {
        if (!$template->validate()) {
            return false;
        }

        $db = Craft::$app->getDb();
        $transaction = $db->beginTransaction();

        try {
            if (!$template->save()) {
                $transaction->rollBack();
                return false;
            }

            $existing = TemplateContentRecord::find()
                ->where(['templateId' => $template->id])
                ->indexBy('language')
                ->all();

            foreach ($contentByLanguage as $language => $content) {
                $subject = trim((string)($content['subject'] ?? ''));
                $body = (string)($content['body'] ?? '');

                if ($subject === '' && $body === '') {
                    // Nothing provided for this language — remove any existing row.
                    if (isset($existing[$language])) {
                        $existing[$language]->delete();
                        unset($existing[$language]);
                    }
                    continue;
                }

                $row = $existing[$language] ?? new TemplateContentRecord([
                    'templateId' => $template->id,
                    'language' => $language,
                ]);

                $row->subject = $subject;
                $row->body = $body;

                if (!$row->save()) {
                    $transaction->rollBack();
                    return false;
                }

                unset($existing[$language]);
            }

            $transaction->commit();
            return true;
        } catch (\Throwable $e) {
            $transaction->rollBack();
            throw $e;
        }
    }

    public function deleteTemplateById(int $id): bool
    {
        $template = TemplateRecord::findOne($id);
        return $template && (bool)$template->delete();
    }

    /**
     * Resolves the content a given recipient language should see for a
     * template, with the same fallback chain Craft uses for system messages:
     * exact language match -> primary site's language -> first available.
     */
    public function resolveContent(TemplateRecord $template, string $language): ?TemplateContentRecord
    {
        $byLanguage = [];
        foreach ($template->getContent()->all() as $content) {
            /** @var TemplateContentRecord $content */
            $byLanguage[$content->language] = $content;
        }

        if (empty($byLanguage)) {
            return null;
        }

        if (isset($byLanguage[$language])) {
            return $byLanguage[$language];
        }

        $primaryLanguage = Craft::$app->getSites()->getPrimarySite()->language;
        if (isset($byLanguage[$primaryLanguage])) {
            return $byLanguage[$primaryLanguage];
        }

        return reset($byLanguage);
    }
}
