<?php

namespace App\Filament\Pages;

use App\Models\SiteConfiguration as SiteConfigurationModel;
use App\Rules\SafeStorefrontLink;
use App\Services\MediaUploader;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions as SchemaActions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use UnitEnum;

class SiteConfiguration extends Page
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Site Configuration';

    protected static ?string $title = 'Site Configuration';

    protected static ?string $slug = 'site-configuration';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user && ($user->hasRole('super_admin') || $user->can('manage_site_configuration'));
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(SiteConfigurationModel::current()->formData());
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data')->operation('edit');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Site configuration sections')
                ->persistTabInQueryString('tab')
                ->tabs([
                    Tabs\Tab::make('Brand & admin')
                        ->icon('heroicon-o-sparkles')
                        ->schema([
                            Section::make('Storefront identity')
                                ->description('These values appear in the storefront header, footer, browser title, and shared page metadata.')
                                ->columns(['default' => 1, 'md' => 2])
                                ->schema([
                                    TextInput::make('app_title')
                                        ->label('App title')
                                        ->required()->maxLength(255)
                                        ->helperText('For example: Kima Gifts.'),
                                    TextInput::make('app_subtitle')
                                        ->label('App slogan / subtitle')
                                        ->required()->maxLength(255)
                                        ->helperText('A short line displayed beside or below the app title.'),
                                    TextInput::make('app_slogan')
                                        ->label('Brand slogan')
                                        ->required()->maxLength(255)
                                        ->columnSpanFull()
                                        ->helperText('Used for the storefront announcement and brand messaging.'),
                                    FileUpload::make('app_icon_path')
                                        ->label('App icon / logo')
                                        ->image()->disk('public')->directory('site/brand')
                                        ->maxSize(4096)
                                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                        ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'site/brand'))
                                        ->helperText('Square PNG, JPEG, or WebP recommended. Leave empty to use the Kima monogram.')
                                        ->columnSpanFull(),
                                ])->columnSpanFull(),
                            Section::make('Admin portal')
                                ->description('Customize the operations portal without changing the customer-facing title.')
                                ->schema([
                                    TextInput::make('admin_title')
                                        ->label('Admin portal title')
                                        ->required()->maxLength(255)
                                        ->helperText('Shown in the admin sidebar and panel branding.'),
                                ])->columnSpanFull(),
                        ]),
                    Tabs\Tab::make('Contact & social')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->schema([
                            Section::make('Contact information')
                                ->description('Shown on the Contact page and in the storefront footer. Blank optional values are hidden.')
                                ->columns(['default' => 1, 'md' => 2])
                                ->schema([
                                    TextInput::make('contact_email')
                                        ->label('Contact email')->email()->maxLength(190)
                                        ->autocomplete('email'),
                                    TextInput::make('contact_phone')
                                        ->label('Phone / WhatsApp')->tel()->maxLength(64)
                                        ->autocomplete('tel'),
                                    Textarea::make('contact_address')
                                        ->label('Address')->rows(3)->maxLength(1000)
                                        ->columnSpanFull(),
                                    Textarea::make('working_hours')
                                        ->label('Working hours')->rows(3)->maxLength(500)
                                        ->helperText('Include days, times, and timezone, for example: Mon–Sat, 8:00–18:00 EAT.')
                                        ->columnSpanFull(),
                                ])->columnSpanFull(),
                            Section::make('Social media accounts')
                                ->description('Add only the accounts Kima actually uses. Inactive accounts are not displayed on the storefront.')
                                ->schema([
                                    Repeater::make('social_links')
                                        ->label('Social accounts')
                                        ->addActionLabel('Add social account')
                                        ->itemLabel(fn (array $state): string => (string) ($state['platform'] ?? 'Social account'))
                                        ->defaultItems(0)->collapsible()->reorderableWithButtons()
                                        ->columns(['default' => 1, 'md' => 3])
                                        ->schema([
                                            Select::make('platform')
                                                ->label('Platform')
                                                ->options(self::socialPlatforms())
                                                ->required()->searchable(),
                                            TextInput::make('url')
                                                ->label('Profile URL')
                                                ->required()->maxLength(2048)
                                                ->rule(new SafeStorefrontLink(false))
                                                ->placeholder('https://instagram.com/kimagifts')
                                                ->columnSpan(2),
                                            Toggle::make('is_active')
                                                ->label('Show on storefront')
                                                ->default(true),
                                        ])->columnSpanFull(),
                                ])->columnSpanFull(),
                        ]),
                    Tabs\Tab::make('Homepage hero')
                        ->icon('heroicon-o-photo')
                        ->schema([
                            Section::make('Hero slider')
                                ->description('Add one or more slides for the frontend home page. Each slide needs an image and title; buttons are optional. If no active slides are configured, the existing occasion hero is used.')
                                ->schema([
                                    Repeater::make('hero_slides')
                                        ->label('Homepage slides')
                                        ->addActionLabel('Add hero slide')
                                        ->itemLabel(fn (array $state): string => (string) ($state['title'] ?? 'New hero slide'))
                                        ->defaultItems(0)->collapsible()->reorderableWithButtons()
                                        ->schema([
                                            FileUpload::make('image')
                                                ->label('Slider image')
                                                ->image()->disk('public')->directory('site/hero')
                                                ->maxSize(8192)
                                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                                ->saveUploadedFileUsing(fn (UploadedFile $file): string => app(MediaUploader::class)->store($file, 'site/hero'))
                                                ->requiredWithout('image_url')
                                                ->helperText('Upload a landscape image (JPEG, PNG, or WebP), or use the image URL/path field below.')
                                                ->columnSpanFull(),
                                            TextInput::make('image_url')
                                                ->label('Image URL or root-relative path (alternative)')
                                                ->maxLength(2048)
                                                ->rule(new SafeStorefrontLink)
                                                ->requiredWithout('image')
                                                ->placeholder('/images/hero-surprise.jpg')
                                                ->columnSpanFull(),
                                            TextInput::make('title')
                                                ->label('Title text')
                                                ->required()->maxLength(160)
                                                ->columnSpanFull(),
                                            Textarea::make('description')
                                                ->label('Description')
                                                ->rows(4)->maxLength(1000)
                                                ->columnSpanFull(),
                                            TextInput::make('button_text')
                                                ->label('Primary button text')->maxLength(80),
                                            TextInput::make('button_link')
                                                ->label('Primary button link')->maxLength(2048)
                                                ->rule(new SafeStorefrontLink)
                                                ->placeholder('/gifts or https://example.com'),
                                            TextInput::make('secondary_button_text')
                                                ->label('Secondary button text')->maxLength(80),
                                            TextInput::make('secondary_button_link')
                                                ->label('Secondary button link')->maxLength(2048)
                                                ->rule(new SafeStorefrontLink)
                                                ->placeholder('/#occasions'),
                                            TextInput::make('sort_order')
                                                ->label('Slide order')->integer()->minValue(0)->default(0)->required(),
                                            Toggle::make('is_active')
                                                ->label('Active slide')->default(true),
                                        ])->columns(['default' => 1, 'md' => 2])->columnSpanFull(),
                                ])->columnSpanFull(),
                        ]),
                ])->columnSpanFull(),
        ]);
    }

    /** @param array<string, mixed> $attributes
     * @return array<string, mixed>
     */
    protected function getDataForValidation($rules): array
    {
        $attributes = parent::getDataForValidation($rules);

        if (! isset($attributes['data']) || ! is_array($attributes['data'])) {
            return $attributes;
        }

        $attributes['data'] = [
            ...SiteConfigurationModel::current()->formData(),
            ...$attributes['data'],
        ];

        return $attributes;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('site-configuration-form')
                ->livewireSubmitHandler('save')
                ->footer([
                    SchemaActions::make($this->getFormActions())
                        ->alignment($this->getFormActionsAlignment())
                        ->fullWidth(false)
                        ->sticky($this->areFormActionsSticky())
                        ->key('form-actions'),
                ]),
        ]);
    }

    #[Exposed]
    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $data = Arr::only($this->form->getState(), SiteConfigurationModel::formFields());
        foreach (['social_links', 'hero_slides'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = array_values(is_array($data[$field]) ? $data[$field] : []);
            }
        }

        $record = SiteConfigurationModel::current();
        $record->update($data);
        $this->form->fill($record->fresh()->formData());

        Notification::make()
            ->success()
            ->title('Site configuration saved.')
            ->body('The storefront and admin portal now use the saved settings.')
            ->send();
    }

    /** @return array<int, Action> */
    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Save configuration')
                ->icon('heroicon-o-check')
                ->submit('save')
                ->keyBindings(['mod+s']),
        ];
    }

    /** @return array<string, string> */
    private static function socialPlatforms(): array
    {
        return [
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'tiktok' => 'TikTok',
            'x' => 'X / Twitter',
            'twitter' => 'Twitter',
            'youtube' => 'YouTube',
            'linkedin' => 'LinkedIn',
            'whatsapp' => 'WhatsApp',
            'telegram' => 'Telegram',
            'website' => 'Website',
        ];
    }
}
