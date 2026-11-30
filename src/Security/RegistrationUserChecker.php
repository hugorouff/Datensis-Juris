<?php
namespace App\Security;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;
final class RegistrationUserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void {}
    public function checkPostAuth(UserInterface $user, ?\Symfony\Component\Security\Core\Authentication\Token\TokenInterface $token = null): void {}
}
