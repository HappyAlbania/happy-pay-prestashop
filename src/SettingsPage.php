<?php
/**
 * @copyright Happy Pay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0
 */
declare(strict_types=1);

namespace HappyPay\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The module's settings page in the back office.
 */
final class SettingsPage
{
    use TranslatesTexts;

    private const SUBMIT = 'submitHappypay';
    private const DOWNLOAD_LOG = 'downloadHappypayLog';

    private int $shopId;

    public function __construct(private \Happypay $module, private \Context $context)
    {
        $this->shopId = (int) $context->shop->id;
    }

    public function render(): string
    {
        if (\Tools::isSubmit(self::DOWNLOAD_LOG)) {
            $this->sendLog();
        }

        $messages = '';
        if (\Tools::isSubmit(self::SUBMIT)) {
            $errors = $this->findInputErrors();
            $messages = $errors ? $this->module->displayError($errors) : $this->save();
        } elseif (Config::isOn(Config::ENABLED, $this->shopId)) {
            $problems = $this->findProblems();
            $messages = $problems ? $this->module->displayWarning($problems) : '';
        }

        return $messages . $this->renderForm() . $this->renderInformation();
    }

    /**
     * Saves the form, then tells the merchant what is missing or whether the credentials work.
     */
    private function save(): string
    {
        foreach ($this->getTextKeys() as $key) {
            \Configuration::updateValue($key, trim((string) \Tools::getValue($key)));
        }
        foreach ([Config::ENABLED, Config::TESTING_MODE, Config::DETAILED_LOG] as $key) {
            \Configuration::updateValue($key, \Tools::getValue($key) ? '1' : '0');
        }
        foreach ([Environment::STAGING, Environment::PRODUCTION] as $name) {
            $key = Config::getKey($name, Config::SECRET_FIELD);
            $secret = trim((string) \Tools::getValue($key));
            if ($secret !== '') { // The form never shows a saved key, so an empty field means "keep it".
                \Configuration::updateValue($key, Config::encrypt($secret));
            }
        }
        Installer::allowCurrency((int) $this->module->id, $this->shopId);

        $saved = $this->trans('Settings saved.', [], 'Modules.Happypay.Admin');
        if (!Config::isOn(Config::ENABLED, $this->shopId)) {
            return $this->module->displayConfirmation($saved);
        }
        $problems = $this->findProblems();
        if ($problems) {
            return $this->module->displayWarning($problems);
        }

        $environment = Environment::getCurrent($this->shopId);
        try {
            $merchant = (new Api($environment))->getMerchant();
        } catch (ApiException $exception) {
            return $this->module->displayError($this->trans(
                'The settings are saved, but Happy Pay did not accept the credentials. %error%',
                ['%error%' => htmlspecialchars($exception->getMessage())],
                'Modules.Happypay.Admin'
            ));
        }

        return $this->module->displayConfirmation($saved . ' ' . $this->describeMerchant($environment, $merchant));
    }

    private function describeMerchant(Environment $environment, \stdClass $merchant): string
    {
        $methods = [];
        if (in_array('wallet', (array) ($merchant->payment_methods ?? []), true)) {
            $methods[] = $this->trans('wallet', [], 'Modules.Happypay.Admin');
        }
        $plans = count((array) ($merchant->available_lms_products ?? []));
        if ($plans > 0) {
            $methods[] = $this->trans('%number% installment plan(s)', ['%number%' => $plans], 'Modules.Happypay.Admin');
        }
        $values = [
            '%name%' => htmlspecialchars((string) ($merchant->name ?? '')),
            '%methods%' => $methods ? implode(', ', $methods) : '0',
        ];

        return $environment->isTesting()
            ? $this->trans('Connected to Happy Pay in Testing mode as "%name%". Available: %methods%. No real money moves.', $values, 'Modules.Happypay.Admin')
            : $this->trans('Connected to Happy Pay in production as "%name%". Available: %methods%. Payments are real.', $values, 'Modules.Happypay.Admin');
    }

    /**
     * What is wrong with the submitted values. Nothing is saved then.
     *
     * @return string[]
     */
    private function findInputErrors(): array
    {
        $errors = [];
        foreach (Config::PRODUCTION_URL_FIELDS as $field) {
            $url = trim((string) \Tools::getValue(Config::getKey(Environment::PRODUCTION, $field)));
            if ($url !== '' && (filter_var($url, FILTER_VALIDATE_URL) === false || stripos($url, 'https://') !== 0)) {
                $errors[] = $this->trans(
                    '"%field%" must be an address that starts with https://.',
                    ['%field%' => $this->getFieldLabels()[$field]],
                    'Modules.Happypay.Admin'
                );
            }
        }
        $minutes = trim((string) \Tools::getValue(Config::PENDING_TIMEOUT));
        if (!ctype_digit($minutes) || (int) $minutes < Config::MIN_TIMEOUT_MINUTES || (int) $minutes > Config::MAX_TIMEOUT_MINUTES) {
            $errors[] = $this->trans(
                'The payment timeout must be between %min% and %max% minutes.',
                ['%min%' => Config::MIN_TIMEOUT_MINUTES, '%max%' => Config::MAX_TIMEOUT_MINUTES],
                'Modules.Happypay.Admin'
            );
        }

        return $errors;
    }

    /**
     * Reasons why Happy Pay is hidden at checkout.
     *
     * @return string[]
     */
    private function findProblems(): array
    {
        $problems = [];
        $environment = Environment::getCurrent($this->shopId);
        $missing = array_map(function (string $field): string {
            return $this->getFieldLabels()[$field];
        }, $environment->getMissingFields());
        if ($missing) {
            $values = ['%fields%' => implode(', ', $missing)];
            $problems[] = $environment->isTesting()
                ? $this->trans('Testing mode is on, but these staging credentials are empty: %fields%.', $values, 'Modules.Happypay.Admin')
                : $this->trans('Testing mode is off, but these production credentials are empty: %fields%. Your Happy Pay contact person sends them to you.', $values, 'Modules.Happypay.Admin');
        }
        if ((int) \Currency::getIdByIsoCode(Checkout::CURRENCY, $this->shopId) === 0) {
            $problems[] = $this->trans('The shop needs the currency Albanian lek (ALL). Add it in International > Localization > Currencies.', [], 'Modules.Happypay.Admin');
        }
        if (strpos(Payments::getCallbackUrl($this->shopId), 'https://') !== 0) {
            $problems[] = $this->trans('SSL is off. Happy Pay reports payments to https addresses only. Enable SSL in Shop Parameters > General.', [], 'Modules.Happypay.Admin');
        }
        if ($problems) {
            $problems[] = $this->trans('Until this is fixed, Happy Pay is hidden at checkout.', [], 'Modules.Happypay.Admin');
        }

        return $problems;
    }

    private function renderForm(): string
    {
        $form = new \HelperForm();
        $form->module = $this->module;
        $form->submit_action = self::SUBMIT;
        $form->currentIndex = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->module->name]);
        $form->token = ''; // Is in the link already.
        $form->default_form_language = (int) \Configuration::get('PS_LANG_DEFAULT');
        $form->fields_value = $this->getFormValues();

        return $form->generateForm([
            $this->getPanel($this->trans('Happy Pay', [], 'Modules.Happypay.Admin'), 'icon-cogs', '', [
                $this->getSwitch(
                    Config::ENABLED,
                    $this->trans('Enabled', [], 'Modules.Happypay.Admin'),
                    $this->trans('Offer Happy Pay at checkout. Switch it off here rather than disabling the module: a disabled module does not receive the payments of orders that are still open.', [], 'Modules.Happypay.Admin')
                ),
                $this->getSwitch(
                    Config::TESTING_MODE,
                    $this->trans('Testing mode', [], 'Modules.Happypay.Admin'),
                    $this->trans('Yes: payments run on the Happy Pay staging environment with the staging credentials, no real money moves, and customers see a test notice at checkout. No: real payments with the production credentials.', [], 'Modules.Happypay.Admin')
                ),
            ]),
            $this->getPanel(
                $this->trans('Staging credentials', [], 'Modules.Happypay.Admin'),
                'icon-wrench',
                $this->trans('Used while Testing mode is on. You get them from your Happy Pay contact person.', [], 'Modules.Happypay.Admin'),
                $this->getCredentialInputs(Environment::STAGING, Config::CREDENTIAL_FIELDS)
            ),
            $this->getPanel(
                $this->trans('Production credentials', [], 'Modules.Happypay.Admin'),
                'icon-key',
                $this->trans('Used when Testing mode is off. Your Happy Pay contact person sends you all of these values when you go live.', [], 'Modules.Happypay.Admin'),
                $this->getCredentialInputs(Environment::PRODUCTION, array_merge(Config::PRODUCTION_URL_FIELDS, Config::CREDENTIAL_FIELDS))
            ),
            $this->getPanel($this->trans('Advanced', [], 'Modules.Happypay.Admin'), 'icon-sliders', '', [
                [
                    'type' => 'text',
                    'name' => Config::PENDING_TIMEOUT,
                    'label' => $this->trans('Payment timeout', [], 'Modules.Happypay.Admin'),
                    'suffix' => $this->trans('minutes', [], 'Modules.Happypay.Admin'),
                    'class' => 'fixed-width-sm',
                    'desc' => $this->trans('Orders that are not paid in this time are cancelled together with their payment page.', [], 'Modules.Happypay.Admin'),
                ],
                $this->getSwitch(
                    Config::DETAILED_LOG,
                    $this->trans('Detailed log in production', [], 'Modules.Happypay.Admin'),
                    $this->trans('Writes full requests and answers to the log. In Testing mode they are always written. Keys and signatures are never written.', [], 'Modules.Happypay.Admin')
                ),
            ]),
        ]);
    }

    private function getPanel(string $title, string $icon, string $description, array $inputs): array
    {
        return ['form' => array_filter([
            'legend' => ['title' => $title, 'icon' => $icon],
            'description' => $description,
            'input' => $inputs,
            'submit' => ['title' => $this->trans('Save', [], 'Modules.Happypay.Admin')],
        ])];
    }

    private function getSwitch(string $key, string $label, string $description): array
    {
        return [
            'type' => 'switch',
            'name' => $key,
            'label' => $label,
            'desc' => $description,
            'is_bool' => true,
            'values' => [
                ['id' => $key . '_on', 'value' => 1, 'label' => $this->trans('Yes', [], 'Modules.Happypay.Admin')],
                ['id' => $key . '_off', 'value' => 0, 'label' => $this->trans('No', [], 'Modules.Happypay.Admin')],
            ],
        ];
    }

    /**
     * @param string[] $fields
     */
    private function getCredentialInputs(string $environmentName, array $fields): array
    {
        return array_map(function (string $field) use ($environmentName): array {
            $key = Config::getKey($environmentName, $field);
            $input = ['type' => 'text', 'name' => $key, 'label' => $this->getFieldLabels()[$field]];
            if ($field === Config::SECRET_FIELD) {
                $input['type'] = 'password';
                $input['desc'] = Config::getSecret($key, $this->shopId) !== ''
                    ? $this->trans('Saved. Leave the field empty to keep it.', [], 'Modules.Happypay.Admin')
                    : $this->trans('Not entered yet.', [], 'Modules.Happypay.Admin');
            }

            return $input;
        }, $fields);
    }

    /**
     * @return array<string, string> Label of every credential field
     */
    private function getFieldLabels(): array
    {
        return [
            'API_URL' => $this->trans('API URL', [], 'Modules.Happypay.Admin'),
            'PAYMENT_PAGE_URL' => $this->trans('Payment page URL', [], 'Modules.Happypay.Admin'),
            'ACCESS_KEY' => $this->trans('Access key', [], 'Modules.Happypay.Admin'),
            'SECRET_KEY' => $this->trans('Secret key', [], 'Modules.Happypay.Admin'),
            'TERMINAL' => $this->trans('Terminal UUID', [], 'Modules.Happypay.Admin'),
            'CATEGORY' => $this->trans('Category UID', [], 'Modules.Happypay.Admin'),
            'MERCHANT_NAME' => $this->trans('Merchant name', [], 'Modules.Happypay.Admin'),
            'MCC' => $this->trans('Merchant category code (MCC)', [], 'Modules.Happypay.Admin'),
        ];
    }

    /**
     * Keys of all text settings except the secret keys.
     *
     * @return string[]
     */
    private function getTextKeys(): array
    {
        $keys = [Config::PENDING_TIMEOUT];
        foreach (array_diff(Config::CREDENTIAL_FIELDS, [Config::SECRET_FIELD]) as $field) {
            $keys[] = Config::getKey(Environment::STAGING, $field);
            $keys[] = Config::getKey(Environment::PRODUCTION, $field);
        }
        foreach (Config::PRODUCTION_URL_FIELDS as $field) {
            $keys[] = Config::getKey(Environment::PRODUCTION, $field);
        }

        return $keys;
    }

    /**
     * Saved values, or the submitted ones when they were refused. Secret keys are never sent to the browser.
     */
    private function getFormValues(): array
    {
        $values = [
            Config::getKey(Environment::STAGING, Config::SECRET_FIELD) => '',
            Config::getKey(Environment::PRODUCTION, Config::SECRET_FIELD) => '',
        ];
        foreach (array_merge($this->getTextKeys(), [Config::ENABLED, Config::TESTING_MODE, Config::DETAILED_LOG]) as $key) {
            $values[$key] = \Tools::getValue($key, Config::get($key, $this->shopId));
        }

        return $values;
    }

    private function renderInformation(): string
    {
        $lastRun = Checker::getLastRunTime();
        $this->context->smarty->assign([
            'happypay_callback_url' => Payments::getCallbackUrl($this->shopId),
            'happypay_cron_url' => $this->context->link->getModuleLink(
                $this->module->name,
                'cron',
                ['token' => Config::get(Config::CRON_TOKEN, $this->shopId)],
                true
            ),
            'happypay_last_check' => $lastRun > 0 ? \Tools::displayDate(date('Y-m-d H:i:s', $lastRun), true) : '',
            'happypay_runs_by_itself' => function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request'),
            'happypay_log_file' => is_file(Logger::getFile()) ? 'var/logs/' . basename(Logger::getFile()) : '',
            'happypay_log_url' => $this->context->link->getAdminLink('AdminModules', true, [], [
                'configure' => $this->module->name,
                self::DOWNLOAD_LOG => 1,
            ]),
            'happypay_docs_url' => \Happypay::DOCS_URL,
            'happypay_version' => $this->module->version,
        ]);

        return $this->module->fetch('module:happypay/views/templates/admin/information.tpl');
    }

    private function sendLog(): void
    {
        $file = Logger::getFile();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="happypay.log"');
        if (is_file($file)) {
            readfile($file);
        }
        exit;
    }
}
