<?php
namespace App\Security;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
final class AdministrationJuridiqueVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool { return $attribute === 'ADMIN_JURIDIQUE'; }
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?\Symfony\Component\Security\Core\Authorization\Voter\Vote $vote = null): bool
    {
        $user = $token->getUser();
        return $user instanceof User && in_array('ROLE_ADMIN', $user->getRoles(), true) && in_array('ROLE_CHEF_CABINET', $user->getRoles(), true);
    }
}
