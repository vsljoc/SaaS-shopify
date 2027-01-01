<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\Ai\ChatCostGuard;
use App\Services\Ai\WebChats;
use App\Services\Ai\WidgetDeployments;
use App\Services\Ai\WidgetLook;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** A chatbot on a website: where it shows, how it looks, what it asks and what it may spend. */
class AiChatbotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // KnowledgeService::assistant() decides who may change an assistant.
    }

    public function rules(): array
    {
        $credits = ['required', 'regex:/\A\d{1,4}(?:\.\d{1,6})?\z/'];

        return ['name' => 'required|string|max:100', 'site' => ['nullable', 'string', 'regex:/\A(?:pages|[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})\z/i'], 'on_pages_shown' => 'nullable|boolean', 'on_pages' => 'nullable|array|max:200', 'on_pages.*' => 'integer', 'origin' => 'nullable|required_without:site|string|max:255', 'greeting' => 'required|string|max:250',
            'theme' => 'required|in:'.implode(',', array_keys(WidgetLook::THEMES)), 'title' => 'nullable|string|max:60', 'subtitle' => 'nullable|string|max:120', 'launcher_label' => 'nullable|string|max:40',
            'own_colour' => 'nullable|boolean', 'accent' => ['nullable', 'regex:/\A#[0-9a-fA-F]{6}\z/'], 'position' => 'required|in:left,right',
            'daily_limit' => $credits, 'monthly_limit' => $credits, 'enabled' => 'nullable|boolean', 'consent' => 'accepted',
            'chat_ai_replies' => 'nullable|integer|min:1|max:'.ChatCostGuard::MAX_CHAT_REPLIES, 'visitor_hourly_replies' => 'nullable|integer|min:1|max:'.ChatCostGuard::MAX_HOURLY_REPLIES,
            'ai_replies' => 'nullable|boolean', 'ask_name' => 'nullable|in:off,optional,required', 'ask_email' => 'nullable|in:off,optional,required', 'ask_phone' => 'nullable|in:off,optional,required',
            'fields' => 'nullable|array|max:'.WebChats::MAX_FIELDS, 'fields.*.label' => 'nullable|string|max:80', 'fields.*.type' => 'nullable|in:text,choice', 'fields.*.options' => 'nullable|string|max:500', 'fields.*.required' => 'nullable|boolean',
            'handover_message' => 'nullable|string|max:500',
            'quick_replies' => 'nullable|array|max:8', 'quick_replies.*.type' => 'required|in:message,link,person,booking', 'quick_replies.*.label' => 'nullable|string|max:40', 'quick_replies.*.value' => 'nullable|string|max:500',
            'hours_enabled' => 'nullable|boolean', 'hours' => 'nullable|array', 'hours_schedule' => 'nullable|integer', 'timezone' => 'nullable|string|max:64', 'offline_message' => 'nullable|string|max:500', 'booking' => 'nullable|string|max:40'];
    }

    public function messages(): array
    {
        return ['origin.required_without' => 'Choose one of your sites, or enter the address of another website.', 'site.regex' => 'Choose one of your sites.',
            'consent.accepted' => 'Tick the box that allows visitor questions to be sent to the AI provider.',
            'daily_limit.regex' => 'The daily credits cap must be a number such as 10 or 2.5.', 'monthly_limit.regex' => 'The monthly credits cap must be a number such as 100 or 2.5.',
            'accent.regex' => 'Choose a colour such as #0f766e.'];
    }

    public function attributes(): array
    {
        return ['site' => 'site', 'origin' => 'website address', 'chat_ai_replies' => 'AI replies per chat', 'visitor_hourly_replies' => 'AI replies per visitor per hour', 'daily_limit' => 'daily credits cap', 'monthly_limit' => 'monthly credits cap',
            'launcher_label' => 'text on the chat button', 'handover_message' => 'message when the chat goes to your team', 'fields' => 'questions', 'fields.*.label' => 'question', 'fields.*.type' => 'question type', 'fields.*.options' => 'choices',
            'quick_replies' => 'quick replies', 'quick_replies.*.type' => 'quick reply type', 'quick_replies.*.label' => 'quick reply label', 'quick_replies.*.value' => 'quick reply message or link'];
    }

    /** When the form only asks, the save itself is tried and taken back, so what it would refuse is said in the step it is about. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            if (! $this->isPrecognitive()) {
                return;
            }
            $all = validator($this->all(), array_diff_key($this->rules(), ['consent' => 1]));
            if ($all->fails()) {
                return; // the rules above say that themselves, each in its own step
            }
            $refusals = app(WidgetDeployments::class)->refusals($this->user(), (string) $this->route('assistant'), $all->validated(), $this->route('deployment'));
            foreach ($refusals as $field => $messages) {
                if (! $v->errors()->has($field)) {
                    $v->errors()->add($field, $messages[0]);
                }
            }
        });
    }
}
