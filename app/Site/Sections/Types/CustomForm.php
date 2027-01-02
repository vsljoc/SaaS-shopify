<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Leads\CollectsLeads;
use App\Site\Leads\LeadForm;
use App\Site\Leads\Question;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\Sections\SectionView;

/** A form the owner puts together from questions (design/notes/LEADS.md, "Custom forms"). */
final class CustomForm extends SectionType implements CollectsLeads
{
    private const THANKS = 'Thank you! We got your answers.';

    public function key(): string { return 'custom-form'; }

    public function name(): string { return 'Custom form'; }

    public function group(): string { return 'contact'; }

    public function description(): string { return 'Your own form: add the questions you want and choose where the answers go.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text', 600),
            Field::select('layout', 'Layout', ['stacked' => 'Heading above the form', 'beside' => 'Heading beside the form']),
            Field::text('submit_label', 'Send button label', 40),
            Field::text('success_text', 'Thank-you line after sending', 200),
            LeadForm::deliverField(),
            Field::text('notify_email', 'Email address for the answers (optional)', 254)->help('Leave it empty to get them at your account email.'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40)->help('Write a name such as apply, then link a button to #apply to open this form.'),
        ];
    }

    public function blocks(): array
    {
        return Question::blocks();
    }

    public function blockList(): string
    {
        return 'Questions';
    }

    public function defaults(): array
    {
        return ['heading' => 'Fill in this form', 'submit_label' => 'Send', 'success_text' => self::THANKS];
    }

    public function defaultBlocks(): array
    {
        return [
            ['type' => 'name', 'settings' => ['label' => 'Your name', 'required' => true, 'help' => '', 'width' => 'half']],
            ['type' => 'email', 'settings' => ['label' => 'Email', 'required' => true, 'help' => '', 'width' => 'half']],
            ['type' => 'long', 'settings' => ['label' => 'How can we help?', 'required' => false, 'help' => '']],
        ];
    }

    public function validate(array $settings): array
    {
        if (filled($settings['notify_email'] ?? '') && ! SectionView::email((string) $settings['notify_email'])) {
            return ['notify_email' => 'Enter a valid email address.'];
        }

        return [];
    }

    public function leadForm(array $settings, array $blocks = []): ?LeadForm
    {
        $questions = Question::fromBlocks($blocks);

        return $questions === [] ? null : new LeadForm(
            kind: 'form',
            title: trim((string) ($settings['heading'] ?? '')) ?: 'Form',
            fields: [],
            notifyEmail: SectionView::email((string) ($settings['notify_email'] ?? '')),
            successText: trim((string) ($settings['success_text'] ?? '')) ?: self::THANKS,
            deliver: LeadForm::deliverFrom($settings),
            questions: $questions,
        );
    }

    /** Hidden while it has no questions. */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $form = $this->leadForm($settings, $blocks);

        return $form ? ['form' => $form] : null;
    }
}
