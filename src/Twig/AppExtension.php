<?php

namespace App\Twig;

use App\Service\PointsAttention;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class AppExtension extends AbstractExtension
{
    public function __construct(private readonly PointsAttention $pointsAttention, private readonly \App\Service\PreferencesCabinet $preferences, private readonly \Doctrine\ORM\EntityManagerInterface $em, private readonly \Symfony\Bundle\SecurityBundle\Security $security)
    {
    }

    public function getFilters(): array
    {
        return [new TwigFilter('time_ago', $this->timeAgo(...)), new TwigFilter('valeur_questionnaire', $this->valeurQuestionnaire(...))];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('preferences_cabinet', $this->preferences->lire(...)),
            new TwigFunction('nb_notifications_inscription', $this->nbNotifications(...)),
            new TwigFunction('sections', $this->sections(...)),
            new TwigFunction('nb_points_attention', $this->pointsAttention->count(...)),
        ];
    }

    public function nbNotifications(): int
    {
        if (!$this->security->isGranted('ROLE_ADMIN')) { return 0; }
        $n = 0;
        foreach ($this->em->getRepository(\App\Entity\EntreeCabinet::class)->findBy(['rubrique'=>'notification-inscription']) as $e) { if (!($e->getDonnees()['lu'] ?? false)) { ++$n; } }
        return $n;
    }

    public function valeurQuestionnaire(mixed $valeur, array $champ): string
    {
        if ($valeur === null || $valeur === '') { return 'Non renseigné'; }
        if (($champ['type'] ?? '') === 'date' && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $valeur)) {
            return implode('/', array_reverse(explode('-', (string) $valeur)));
        }
        if (($champ['type'] ?? '') !== 'number') { return (string) $valeur; }
        $nombre = str_replace(["\u{00a0}", "\u{202f}", ' ', ','], ['', '', '', '.'], (string) $valeur);
        if (!is_numeric($nombre)) { return (string) $valeur; }
        $libelle = (string) ($champ['label'] ?? '');
        $unite = str_contains($libelle, '€') ? ' €' : (str_contains($libelle, '%') ? ' %' : '');
        $decimales = $unite !== '' || (float) $nombre !== floor((float) $nombre) ? 2 : 0;
        return number_format((float) $nombre, $decimales, ',', ' ').$unite;
    }

    /** Entrées du sous-menu « Tableau de bord » : slug => libellé. */
    public function sections(): array
    {
        return [
            'annonces-legales' => 'Publications',
            'dernieres-missions' => 'Activité récente',
            'formalites' => 'Démarches',
            'juridique-annuel' => 'Suivi annuel',
            'signatures-electroniques' => 'Signatures',
            'surveillance-des-contrats' => 'Suivi des contrats',
            'teledeclarations' => 'Déclarations',
            'points-d-attention' => 'À vérifier',
        ];
    }

    public function timeAgo(?\DateTimeInterface $date): string
    {
        if ($date === null) {
            return '';
        }

        $diff = (new \DateTimeImmutable())->diff($date);

        return match (true) {
            $diff->y >= 1 => $diff->y === 1 ? 'il y a un an' : sprintf('il y a %d ans', $diff->y),
            $diff->m >= 1 => $diff->m === 1 ? 'il y a un mois' : sprintf('il y a %d mois', $diff->m),
            $diff->d >= 7 => intdiv($diff->d, 7) === 1 ? 'il y a une semaine' : sprintf('il y a %d semaines', intdiv($diff->d, 7)),
            $diff->d >= 1 => $diff->d === 1 ? 'il y a un jour' : sprintf('il y a %d jours', $diff->d),
            $diff->h >= 1 => sprintf('il y a %d h', $diff->h),
            default => 'à l’instant',
        };
    }
}
