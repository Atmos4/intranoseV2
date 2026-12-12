<?php

class StringField extends Field
{
    public ?string $placeholder = "";

    /** Defines the placeholder. Call the method without params to use the label as placeholder */
    public function placeholder(string $text = null): static
    {
        $this->placeholder = $text;
        return $this;
    }

    public function check(string $msg = null): void
    {
        if (!$this->test('/^[\w\sÀ-ÿ\p{P}-]*$/')) {
            $this->set_error($msg ?? "Format invalide");
        }
    }

    public function render()
    {
        $this->attributes(["placeholder" => $this->placeholder ?? $this->label]);
        return parent::render();
    }

    public function __tostring()
    {
        return $this->render();
    }

    public function max_length(int $count, string $msg = null): static
    {
        if ($this->should_test() && strlen($this->value) > $count) {
            $this->set_error($msg ?? "Trop long");
        }
        return $this;
    }

    public function min_length(int $count, string $msg = null): static
    {
        if ($this->should_test() && strlen($this->value ?? "") < $count) {
            $this->set_error($msg ?? "Trop court");
        }
        return $this;
    }
}

class TextAreaField extends StringField
{
    // budget xss protection
    public function check(string $msg = null): void
    {
        if ($this->test('/<script>/')) {
            $this->set_error($msg ?? "Format invalide");
        }
    }

    public function render()
    {
        $this->attributes(["placeholder" => $this->placeholder ?? $this->label]);
        $result = "<textarea {$this->props(false)}>$this->value</textarea>";
        return $this->render_label($result);
    }
}

class RichTextField extends TextAreaField
{
    public int $min_height = 200;
    public bool $enable_images = true;
    public bool $enable_links = true;
    public array $toolbar_options = [];

    /** Readable on both the light and dark themes; false = default colour */
    const TEXT_COLORS = [false, '#e03131', '#e8590c', '#2f9e44', '#1c7ed6', '#ae3ec9', '#868e96'];
    /** Translucent so the theme's text colour stays readable on top of them */
    const HIGHLIGHT_COLORS = [
        false,
        'rgba(255, 212, 59, 0.45)',
        'rgba(81, 207, 102, 0.4)',
        'rgba(77, 171, 247, 0.4)',
        'rgba(255, 107, 107, 0.4)',
        'rgba(204, 93, 232, 0.4)',
    ];
    public ?string $session_id = null;

    function min_height(int $height): static
    {
        $this->min_height = $height;
        return $this;
    }

    function enable_images(bool $enable = true): static
    {
        $this->enable_images = $enable;
        return $this;
    }

    function enable_links(bool $enable = true): static
    {
        $this->enable_links = $enable;
        return $this;
    }

    function toolbar(array $options): static
    {
        $this->toolbar_options = $options;
        return $this;
    }

    function session_id(string $id): static
    {
        $this->session_id = $id;
        return $this;
    }

    function check(string $msg = null): void
    {
        // An emptied editor still posts markup such as "<p><br></p>": treat it as empty
        if (is_string($this->value) && trim(html_entity_decode(strip_tags($this->value, '<img>')), " \t\n\r\0\x0B\u{00A0}") === '') {
            $this->value = '';
        }
        if (preg_match('/<script>/i', $this->value ?? '')) {
            $this->set_error($msg ?? "Format invalide - scripts non autorisés");
        }
    }

    function render()
    {
        $this->attributes([
            "placeholder" => $this->placeholder ?? $this->label,
            "style" => "display:none"
        ]);

        // Build toolbar configuration
        $toolbar = $this->toolbar_options ?: $this->buildDefaultToolbar();
        $toolbar_json = htmlspecialchars(json_encode($toolbar), ENT_QUOTES, 'UTF-8');

        // Generate unique ID for this editor instance
        $editor_id = 'editor-' . uniqid();
        $textarea_id = $this->key . '_textarea';

        // Build textarea attributes manually to avoid duplicate IDs
        $v = htmlspecialchars($this->value ?? '', ENT_QUOTES, 'UTF-8');
        $textarea_attrs = "name=\"{$this->key}\" id=\"{$textarea_id}\""
            . ($this->valid() ? "" : " aria-invalid=\"true\" autofocus")
            . ($this->autocomplete ? " autocomplete=\"{$this->autocomplete}\"" : "")
            . ($this->disabled ? " disabled" : "")
            // No "required" attribute: the browser cannot report it on the hidden textarea and
            // silently blocks the submit; required() is checked server-side instead
            . ($this->readonly ? " readonly" : "")
            . $this->render_attrs();

        $textarea = "<textarea {$textarea_attrs}>{$v}</textarea>";
        $editor = "<div class='editor-container' id='{$editor_id}' style='min-height: {$this->min_height}px;'></div>";

        $config = [
            'enableImages' => $this->enable_images,
            'enableLinks' => $this->enable_links,
            'toolbar' => $toolbar
        ];

        // Add session ID if provided (for organizing uploaded images)
        if ($this->session_id) {
            $config['sessionId'] = $this->session_id;
        }

        $config_json = htmlspecialchars(json_encode($config), ENT_QUOTES, 'UTF-8');

        $wrapper = "<div class='richtext-editor' data-editor-id='{$editor_id}' data-textarea-id='{$textarea_id}' data-config='{$config_json}'>{$editor}{$textarea}</div>";

        // Custom render with label (help attribute handled by parent class if needed)
        if ($this->label) {
            return "<label for=\"{$textarea_id}\">{$this->label}{$wrapper}</label>";
        }

        return $wrapper;
    }

    private function buildDefaultToolbar(): array
    {
        $toolbar = [
            ['bold', 'italic', 'underline', 'strike'],
            [['color' => self::TEXT_COLORS], ['background' => self::HIGHLIGHT_COLORS]],
            [['header' => [1, 2, 3, false]], 'blockquote'],
            [['list' => 'ordered'], ['list' => 'bullet'], ['list' => 'check']],
        ];

        $buttons = [];
        if ($this->enable_links) {
            $buttons[] = 'link';
        }
        if ($this->enable_images) {
            $buttons[] = 'image';
        }
        if (!empty($buttons)) {
            $toolbar[] = $buttons;
        }

        $toolbar[] = ['clean'];

        return $toolbar;
    }
}

class NumberField extends StringField
{
    public function set_type(): void
    {
        $this->type = FieldType::Number;
    }

    public function check(string $msg = null): void
    {
        if (!$this->test("/^[\d]*$/")) {
            $this->set_error($msg ?? "Format invalide");
        }
    }

    /** Set upper limit for the number field */
    public function max(int $count, string $msg = null): static
    {
        if ($this->should_test() && $this->value > $count) {
            $this->set_error($msg ?? "Trop grand");
        }
        return $this;
    }

    /** Set lower limit for the number field */
    public function min(int $count, string $msg = null): static
    {
        if ($this->should_test() && $this->value < $count) {
            $this->set_error($msg ?? "Trop petit");
        }
        return $this;
    }
}

class EmailField extends StringField
{
    public function set_type(): void
    {
        $this->type = FieldType::Email;
    }

    public function check(string $msg = null): void
    {
        if ($this->should_test() && $this->value && !filter_var($this->value, FILTER_VALIDATE_EMAIL)) {
            $this->set_error($msg ?? "Format d'email invalide");
        }
    }
}

class PhoneField extends StringField
{
    public function set_type(): void
    {
        $this->type = FieldType::Phone;
    }

    public function check(string $msg = null): void
    {
        /** The regex now match for between 9 and 14 numbers with an optional + in the begining */
        if ($this->should_test() && $this->required && !$this->test("/^[+]?(\d\s*?){9,14}$/")) {
            $this->set_error($msg ?? "Format de numéro de téléphone invalide");
        }
    }
}

class UrlField extends StringField
{
    public function set_type(): void
    {
        $this->type = FieldType::Url;
    }

    public function check(string $msg = null): void
    {
        if ($this->should_test() && $this->value && !filter_var($this->value, FILTER_VALIDATE_URL)) {
            $this->set_error("Format de l'url invalide");
        }
    }
}

class PasswordField extends StringField
{
    public function set_type(): void
    {
        $this->type = FieldType::Password;
    }

    public function check(?string $msg = null): void {}

    public function secure(): static
    {
        return $this->with_lowercase()->with_uppercase()->with_number()->min_length(8);
    }

    public function with_number(string $msg = null): static
    {
        if ($this->should_test() && !$this->test("/[0-9]+/")) {
            $this->set_error($msg ?? "Doit contenir au moins un chiffre");
        }
        return $this;
    }

    public function with_uppercase(string $msg = null): static
    {
        if ($this->should_test() && !$this->test("/[A-Z]+/")) {
            $this->set_error($msg ?? "Doit contenir au moins une lettre majuscule");
        }
        return $this;
    }

    public function with_lowercase(string $msg = null): static
    {
        if ($this->should_test() && !$this->test("/[a-z]+/")) {
            $this->set_error($msg ?? "Doit contenir au moins une lettre minuscule");
        }
        return $this;
    }
}
