<?php
namespace Apie\LaravelApie\ContextBuilders;

use Apie\Common\Session\FormStateStorage;
use Apie\Core\Context\ApieContext;
use Apie\Core\ContextBuilders\ContextBuilderInterface;
use Apie\Core\ContextConstants;
use Apie\Core\Enums\RequestMethod;
use Apie\Core\ValueObjects\Utils;
use Illuminate\Http\Request;
use Illuminate\Session\SymfonySessionDecorator;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

class SessionContextBuilder implements ContextBuilderInterface
{
    public function __construct(private readonly FormStateStorage $formStateStorage = new FormStateStorage())
    {
    }

    public function process(ApieContext $context): ApieContext
    {
        $request = request();
        // @phpstan-ignore instanceof.alwaysTrue
        if ($request instanceof Request && $request->hasSession()) {
            $session =  $request->session();
            $symfonySession = new SymfonySessionDecorator($session);
            $context = $context->withContext(SessionInterface::class, $symfonySession);
            // TODO: move to its own context builder
            if ($context->getContext(RequestMethod::class, false) === RequestMethod::GET) {
                $formState = $this->formStateStorage->load($symfonySession, FormStateStorage::createFormKey($request->getRequestUri()));
                if ($context->hasContext(ContextConstants::DISPLAY_FORM) && $formState['filled_in'] !== []) {
                    $context = $context->withContext(
                        ContextConstants::RAW_CONTENTS,
                        Utils::toArray($formState['filled_in'])
                    );
                }
                $context = $context->withContext(
                    ContextConstants::VALIDATION_ERRORS,
                    Utils::toArray($formState['validation_errors'])
                );
                // TODO: unset from session
            }
        }

        return $context;
    }
}
