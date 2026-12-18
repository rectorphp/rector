<?php

declare (strict_types=1);
namespace Rector\Symfony\Enum;

final class SymfonyClass
{
    /**
     * @var string
     */
    public const CONTROLLER = 'Symfony\Bundle\FrameworkBundle\Controller\Controller';
    /**
     * @var string
     */
    public const RESPONSE = 'Symfony\Component\HttpFoundation\Response';
    /**
     * @var string
     */
    public const COOKIE = 'Symfony\Component\HttpFoundation\Cookie';
    /**
     * @var string
     */
    public const URL_GENERATOR_INTERFACE = 'Symfony\Component\Routing\Generator\UrlGeneratorInterface';
    /**
     * @var string
     */
    public const YAML = 'Symfony\Component\Yaml\Yaml';
    /**
     * @var string
     */
    public const COMMAND = 'Symfony\Component\Console\Command\Command';
    /**
     * @var string
     */
    public const CONTAINER_AWARE_COMMAND = 'Symfony\Bundle\FrameworkBundle\Command\ContainerAwareCommand';
    /**
     * @var string
     */
    public const PSR_CONTAINER_INTERFACE = 'Psr\Container\ContainerInterface';
    /**
     * @var string
     */
    public const DEPENDENCY_INJECTION_CONTAINER_INTERFACE = 'Symfony\Component\DependencyInjection\ContainerInterface';
    /**
     * @var string
     */
    public const EVENT_DISPATCHER_INTERFACE = 'Symfony\Contracts\EventDispatcher\EventDispatcherInterface';
    /**
     * @var string
     */
    public const VALIDATOR_INTERFACE = 'Symfony\Component\Validator\Validator\ValidatorInterface';
    /**
     * @var string
     */
    public const CONTEXTUAL_VALIDATOR_INTERFACE = 'Symfony\Component\Validator\Validator\ContextualValidatorInterface';
    /**
     * @var string
     */
    public const CONSTRAINT_VALIDATOR = 'Symfony\Component\Validator\ConstraintValidator';
    /**
     * @var string
     */
    public const CONSTRAINT_VALIDATOR_INTERFACE = 'Symfony\Component\Validator\ConstraintValidatorInterface';
    /**
     * @var string
     */
    public const CONSTRAINT_VALIDATOR_TEST_CASE = 'Symfony\Component\Validator\Test\ConstraintValidatorTestCase';
    /**
     * @var string
     */
    public const LOGGER_INTERFACE = 'Psr\Log\LoggerInterface';
    /**
     * @var string
     */
    public const JMS_SERIALIZER_INTERFACE = 'JMS\Serializer\SerializerInterface';
    /**
     * @var string
     */
    public const KERNEL_EVENTS_CLASS = 'Symfony\Component\HttpKernel\KernelEvents';
    /**
     * @var string
     */
    public const CONSOLE_EVENTS_CLASS = 'Symfony\Component\Console\ConsoleEvents';
    /**
     * @var string
     */
    public const EVENT_SUBSCRIBER_INTERFACE = 'Symfony\Component\EventDispatcher\EventSubscriberInterface';
    /**
     * @var string
     */
    public const TRANSLATOR_INTERFACE = 'Symfony\Contracts\Translation\TranslatorInterface';
    /**
     * @var string
     */
    public const SERVICE_CONFIGURATOR = 'Symfony\Component\DependencyInjection\Loader\Configurator\ServiceConfigurator';
    /**
     * @var string
     */
    public const SESSION_INTERFACRE = 'Symfony\Component\HttpFoundation\Session\SessionInterface';
    /**
     * @var string
     */
    public const TOKEN_STORAGE_INTERFACE = 'Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface';
    /**
     * @var string
     */
    public const HTTP_KERNEL_INTERFACE = 'Symfony\Component\HttpKernel\HttpKernelInterface';
    /**
     * @var string
     */
    public const HTTP_KERNEL = 'Symfony\Component\HttpKernel\HttpKernel';
    /**
     * @var string
     */
    public const REQUEST = 'Symfony\Component\HttpFoundation\Request';
    /**
     * @var string
     */
    public const ABSTRACT_CONTROLLER = 'Symfony\Bundle\FrameworkBundle\Controller\AbstractController';
    /**
     * @var string
     */
    public const CONTROLLER_TRAIT = 'Symfony\Bundle\FrameworkBundle\Controller\ControllerTrait';
    /**
     * @var string
     */
    public const AUTHORIZATION_CHECKER = 'Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface';
    /**
     * @var string
     */
    public const REQUEST_STACK = 'Symfony\Component\HttpFoundation\RequestStack';
    /**
     * @var string
     */
    public const CONTAINER_CONFIGURATOR = 'Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator';
    /**
     * @var string
     */
    public const PARAMETER_BAG = 'Symfony\Component\HttpFoundation\ParameterBag';
    /**
     * @var string
     */
    public const RESPONSE_HEADER_BAG = 'Symfony\Component\HttpFoundation\ResponseHeaderBag';
    /**
     * @var string
     */
    public const SYMFONY_STYLE = 'Symfony\Component\Console\Style\SymfonyStyle';
    /**
     * @var string
     */
    public const LOGOUT_EVENT = 'Symfony\Component\Security\Http\Event\LogoutEvent';
    /**
     * @var string
     */
    public const LOGOUT_HANDLER_INTERFACE = 'Symfony\Component\Security\Http\Logout\LogoutHandlerInterface';
    /**
     * @var string
     */
    public const LOGOUT_SUCCESS_HANDLER = 'Symfony\Component\Security\Http\Logout\LogoutSuccessHandlerInterface';
    /**
     * @var string
     */
    public const SYMFONY_VALIDATOR_CONSTRAINTS_COLLECTION = 'Symfony\Component\Validator\Constraints\Collection';
    /**
     * @var string
     */
    public const VALIDATOR_CONSTRAINT = 'Symfony\Component\Validator\Constraint';
    /**
     * @var string
     */
    public const SERVICES_CONFIGURATOR = 'Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator';
    /**
     * @var string
     */
    public const ARGUMENT_RESOLVER_INTERFACE = 'Symfony\Component\HttpKernel\Controller\ArgumentValueResolverInterface';
    /**
     * @var string
     */
    public const VALUE_RESOLVER_INTERFACE = 'Symfony\Component\HttpKernel\Controller\ValueResolverInterface';
    /**
     * @var string
     */
    public const VOTER_INTERFACE = 'Symfony\Component\Security\Core\Authorization\Voter\VoterInterface';
    /**
     * @var string
     */
    public const VOTER_CLASS = 'Symfony\Component\Security\Core\Authorization\Voter\Voter';
    /**
     * @var string
     */
    public const VOTE_CLASS = 'Symfony\Component\Security\Core\Authorization\Voter\Vote';
    /**
     * @var string
     */
    public const USER_INTERFACE = 'Symfony\Component\Security\Core\User\UserInterface';
    /**
     * @var string
     */
    public const ACCESS_DECISION_MANAGER_INTERFACE = 'Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface';
    /**
     * @var string
     */
    public const ROUTE_COLLECTION_BUILDER = 'Symfony\Component\Routing\RouteCollectionBuilder';
    /**
     * @var string
     */
    public const ROUTING_CONFIGURATOR = 'Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator';
    /**
     * @var string
     */
    public const KERNEL = 'Symfony\Component\HttpKernel\Kernel';
    /**
     * @var string
     */
    public const ABSTRACT_TYPE_EXTENSION = 'Symfony\Component\Form\AbstractTypeExtension';
    /**
     * @var string
     */
    public const ABSTRACT_TYPE = 'Symfony\Component\Form\AbstractType';
    /**
     * @var string
     */
    public const FORM_EVENTS = 'Symfony\Component\Form\FormEvents';
    /**
     * @var string
     */
    public const ULID_CLASS = 'Symfony\Component\Uid\Ulid';
}
