<?php

declare(strict_types=1);

/*
 * This file is part of the kreativsoehne/sulu-recaptcha-bundle package.
 *
 * (c) Kreativ&Söhne GmbH
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KreativSoehne\SuluRecaptchaBundle\DependencyInjection;

use KreativSoehne\SuluRecaptchaBundle\Config\BadgeVisibility;
use KreativSoehne\SuluRecaptchaBundle\Config\FormActionSource;
use KreativSoehne\SuluRecaptchaBundle\Config\LoadingMode;
use KreativSoehne\SuluRecaptchaBundle\Config\MissingTokenBehaviour;
use KreativSoehne\SuluRecaptchaBundle\Verification\RecaptchaVerifier;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('sulu_recaptcha');
        /** @var ArrayNodeDefinition $root */
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
                ->booleanNode('enabled')
                    ->defaultTrue()
                    ->info('Switches the whole check off without removing the field from the forms.')
                ->end()
                ->append($this->keyPair('v3', 'reCAPTCHA v3 (score). Without this pair the bundle stays inactive.'))
                ->append($this->keyPair('v2', 'reCAPTCHA v2 checkbox. Separate registration at Google, own key pair.'))
                ->floatNode('default_threshold')
                    ->defaultValue(0.5)
                    ->min(0.0)
                    ->max(1.0)
                    ->info('Score from which a submission passes without a checkbox.')
                ->end()
                ->arrayNode('thresholds')
                    ->useAttributeAsKey('action')
                    ->floatPrototype()
                        ->min(0.0)
                        ->max(1.0)
                    ->end()
                    ->info('Threshold per action, e.g. "contact: 0.5". Overrides the default.')
                ->end()
                ->enumNode('form_action')
                    ->values(\array_column(FormActionSource::cases(), 'value'))
                    ->defaultValue(FormActionSource::DEFAULT_VALUE)
                    ->info('Action of the "recaptcha" field in the dynamic forms of sulu/form-bundle: "field_key" the key of the field, "form_id" "form_<id>", "form_title" the title of the form as a slug.')
                ->end()
                ->enumNode('loading')
                    ->values(\array_column(LoadingMode::cases(), 'value'))
                    ->defaultValue(LoadingMode::OnInteraction->value)
                    ->info('"on_interaction" loads on the first interaction, "on_consent" waits for the consent event first.')
                ->end()
                ->scalarNode('consent_event')
                    ->defaultValue('sulu-recaptcha:consent')
                    ->cannotBeEmpty()
                    ->info('Name of the DOM event the consent solution of the project fires on "document".')
                ->end()
                ->enumNode('on_missing_token')
                    ->values(\array_column(MissingTokenBehaviour::cases(), 'value'))
                    ->defaultValue(MissingTokenBehaviour::Pass->value)
                    ->info('What happens without a token: "pass" lets through, "challenge" asks for the checkbox.')
                ->end()
                ->enumNode('badge')
                    ->values(\array_column(BadgeVisibility::cases(), 'value'))
                    ->defaultValue(BadgeVisibility::DEFAULT_VALUE)
                    ->info('"hidden" removes the floating badge. Google then requires the notice from sulu_recaptcha_notice().')
                ->end()
                ->scalarNode('verify_url')
                    ->defaultValue(RecaptchaVerifier::DEFAULT_VERIFY_URL)
                    ->cannotBeEmpty()
                    ->info('Endpoint of the server side check.')
                ->end()
                ->floatNode('timeout')
                    ->defaultValue(5.0)
                    ->min(0.1)
                    ->info('Hard timeout in seconds. Anything longer counts as unavailable and lets the submission through.')
                ->end()
            ->end();

        return $treeBuilder;
    }

    private function keyPair(string $name, string $info): ArrayNodeDefinition
    {
        $node = new ArrayNodeDefinition($name);

        $node
            ->info($info)
            ->addDefaultsIfNotSet()
            ->children()
                ->scalarNode('site_key')
                    ->defaultValue('')
                    ->info('Public key, ends up in the markup.')
                ->end()
                ->scalarNode('secret')
                    ->defaultValue('')
                    ->info('Secret key, belongs in .env.local and never leaves the server.')
                ->end()
            ->end();

        return $node;
    }
}
