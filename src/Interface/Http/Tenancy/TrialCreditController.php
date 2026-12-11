<?php

declare(strict_types=1);

namespace App\Interface\Http\Tenancy;

use App\Application\Security\ReadCurrentUser;
use App\Application\Tenancy\AdjustTrialCredit;
use App\Domain\Exception\ValidationException;
use App\Domain\Tenancy\CreditAdjustmentKind;
use App\Domain\Tenancy\WorkspaceId;
use App\Interface\Http\BearerToken;
use App\Interface\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class TrialCreditController
{
    public function __construct(
        private ReadCurrentUser $currentUser,
        private AdjustTrialCredit $adjust,
        private TrialCreditPresenter $presenter,
        private JsonResponder $responder,
    ) {
    }

    public function add(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        return $this->adjustCredit($request, $workspaceId, CreditAdjustmentKind::TrialAdd);
    }

    public function remove(ServerRequestInterface $request, WorkspaceId $workspaceId): ResponseInterface
    {
        return $this->adjustCredit($request, $workspaceId, CreditAdjustmentKind::TrialRemove);
    }

    private function adjustCredit(
        ServerRequestInterface $request,
        WorkspaceId $workspaceId,
        CreditAdjustmentKind $kind,
    ): ResponseInterface {
        $actor = $this->currentUser->execute(BearerToken::fromRequest($request));
        $body = JsonBody::from($request);
        $amount = JsonBody::integer($body, 'amountMicros')
            ?? throw new ValidationException('amountMicros', 'amountMicros must be an integer.');
        $reason = trim(JsonBody::string($body, 'reason') ?? '');
        $result = $this->adjust->execute($actor, $workspaceId, $amount, $kind, $reason);

        return $this->responder->respond($this->presenter->present($result));
    }
}
