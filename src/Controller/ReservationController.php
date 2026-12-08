<?php

namespace App\Controller;

use App\Dto\ReservationEtudiant;
use App\Entity\Creneau;
use App\Form\ReservationEtudiantType;
use App\Repository\CreneauRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Attribute\Route;

class ReservationController extends AbstractController
{
    /** Langues déjà ouvertes à la réservation (espagnol et allemand viendront ensuite). */
    private const LANGUES_OUVERTES = ['en'];

    /** Expéditeur des mails de confirmation. */
    private const MAIL_EXPEDITEUR = 'no-reply@univ-catholille.fr';

    private const JOURS = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];
    private const MOIS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** Clé de session : dernier créneau réservé par ce navigateur (pour la page de confirmation). */
    private const SESSION_RESERVATION = 'reservation_confirmee';

    // "/reserver" = le lien « Prendre rendez-vous » et les cartes de langues de la page d'accueil.
    #[Route('/reserver', name: 'app_reserver')]
    public function index(Request $request, CreneauRepository $creneaux): Response
    {
        $langue = $this->langue($request);

        if (!in_array($langue, self::LANGUES_OUVERTES, true)) {
            return $this->render('reservation/index.html.twig', [
                'langue' => $langue,
                'langueNom' => Creneau::LANGUES[$langue],
                'ouverte' => false,
            ]);
        }

        $aujourdhui = new \DateTimeImmutable('today');
        $cetteSemaine = $aujourdhui->modify('monday this week');
        $prochainLibre = $creneaux->findProchainLibre($langue);

        // Semaine affichée : celle de l'adresse, sinon celle du prochain créneau libre, sinon la semaine en cours.
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('semaine'))
            ?: ($prochainLibre?->getDebut()->setTime(0, 0) ?? $aujourdhui);
        $lundi = $date->modify('monday this week');
        $samedi = $lundi->modify('+5 days');

        // Mois du sélecteur de semaine : celui de l'adresse, sinon celui de la semaine affichée.
        $mois = \DateTimeImmutable::createFromFormat('!Y-m-d', $request->query->getString('mois').'-01')
            ?: $lundi->modify('first day of this month');

        // Planning : du lundi au samedi, créneaux rangés par jour.
        $parJour = [];
        foreach ($creneaux->findEntre($langue, $lundi, $lundi->modify('+7 days')) as $creneau) {
            $parJour[$creneau->getDebut()->format('Y-m-d')][] = $creneau;
        }
        $jours = [];
        for ($i = 0; $i < 6; ++$i) {
            $d = $lundi->modify("+$i days");
            $jours[] = [
                'nom' => ucfirst(self::JOURS[(int) $d->format('N')]),
                'date' => $d->format('d/m'),
                'aujourdhui' => $d == $aujourdhui,
                'creneaux' => $parJour[$d->format('Y-m-d')] ?? [],
            ];
        }

        return $this->render('reservation/index.html.twig', [
            'langue' => $langue,
            'langueNom' => Creneau::LANGUES[$langue],
            'ouverte' => true,
            'lundi' => $lundi->format('Y-m-d'),
            'jours' => $jours,
            'libreCetteSemaine' => array_sum(array_map(fn ($j) => count(array_filter($j['creneaux'], fn (Creneau $c) => $c->isReservable())), $jours)),
            'libelleSemaine' => $this->libelleSemaine($lundi, $samedi),
            'semainePrecedente' => $lundi->modify('-7 days')->format('Y-m-d'),
            'semaineSuivante' => $lundi->modify('+7 days')->format('Y-m-d'),
            'cetteSemaine' => $cetteSemaine->format('Y-m-d'),
            'estCetteSemaine' => $lundi == $cetteSemaine,
            'calendrier' => $this->calendrier($langue, $mois, $lundi, $aujourdhui, $creneaux),
            'selecteurOuvert' => $request->query->has('mois'),
            'moisLibelle' => ucfirst(self::MOIS[(int) $mois->format('n')]).' '.$mois->format('Y'),
            'moisPrecedent' => $mois->modify('-1 month')->format('Y-m'),
            'moisSuivant' => $mois->modify('+1 month')->format('Y-m'),
            'prochainLibre' => $prochainLibre,
            'prochainLibreSemaine' => $prochainLibre?->getDebut()->modify('monday this week')->format('Y-m-d'),
        ]);
    }

    #[Route('/reserver/creneau/{id}', name: 'app_reserver_creneau', requirements: ['id' => '\d+'])]
    public function reserver(Creneau $creneau, Request $request, EntityManagerInterface $em, CreneauRepository $creneaux, MailerInterface $mailer, LoggerInterface $logger): Response
    {
        $retourPlanning = $this->redirectToRoute('app_reserver', [
            'langue' => $creneau->getLangue(),
            'semaine' => $creneau->getDebut()->modify('monday this week')->format('Y-m-d'),
        ]);

        if (!in_array($creneau->getLangue(), self::LANGUES_OUVERTES, true) || !$creneau->isReservable()) {
            $this->addFlash('error', 'Ce créneau n\'est plus disponible. Choisissez-en un autre.');

            return $retourPlanning;
        }

        $donnees = new ReservationEtudiant();
        $form = $this->createForm(ReservationEtudiantType::class, $donnees);
        $form->handleRequest($request);

        $dejaReserve = null;

        if ($form->isSubmitted() && $form->isValid()) {
            // Verrouille la ligne : deux étudiants ne peuvent pas prendre le même créneau en même temps.
            $resultat = $em->wrapInTransaction(function (EntityManagerInterface $em) use ($creneau, $donnees, $creneaux): string|Creneau {
                $em->refresh($creneau, LockMode::PESSIMISTIC_WRITE);

                if (!$creneau->isReservable()) {
                    return 'pris';
                }

                $existant = $creneaux->findReservationEtudiant($donnees->email, $creneau->getLangue(), $creneau->getSemestre());
                if (null !== $existant) {
                    return $existant;
                }

                $creneau->reserver(trim($donnees->nom), trim($donnees->prenom), $donnees->filiere, trim($donnees->email));

                return 'ok';
            });

            if ('pris' === $resultat) {
                $this->addFlash('error', 'Désolé, ce créneau vient d\'être réservé par quelqu\'un d\'autre. Choisissez-en un autre.');

                return $retourPlanning;
            }

            if ($resultat instanceof Creneau) {
                $dejaReserve = $resultat;
            } else {
                $request->getSession()->set(self::SESSION_RESERVATION, $creneau->getId());
                $this->envoyerConfirmation($creneau, $mailer, $logger);

                return $this->redirectToRoute('app_reserver_confirmation');
            }
        }

        return $this->render('reservation/reserver.html.twig', [
            'creneau' => $creneau,
            'langueNom' => Creneau::LANGUES[$creneau->getLangue()],
            'dateLibelle' => $this->dateLongue($creneau->getDebut()),
            'form' => $form,
            'dejaReserve' => $dejaReserve,
            'dejaReserveLibelle' => $dejaReserve ? $this->dateLongue($dejaReserve->getDebut()).' à '.$dejaReserve->getDebut()->format('H:i') : null,
        ]);
    }

    #[Route('/reserver/confirmation', name: 'app_reserver_confirmation')]
    public function confirmation(Request $request, CreneauRepository $creneaux): Response
    {
        $id = $request->getSession()->get(self::SESSION_RESERVATION);
        $creneau = $id ? $creneaux->find($id) : null;

        if (null === $creneau || !$creneau->isReserve()) {
            return $this->redirectToRoute('app_reserver');
        }

        return $this->render('reservation/confirmation.html.twig', [
            'creneau' => $creneau,
            'langueNom' => Creneau::LANGUES[$creneau->getLangue()],
            'dateLibelle' => $this->dateLongue($creneau->getDebut()),
        ]);
    }

    private function langue(Request $request): string
    {
        $langue = $request->query->getString('langue', 'en');

        return array_key_exists($langue, Creneau::LANGUES) ? $langue : 'en';
    }

    /**
     * Sélecteur de semaine : le mois découpé en semaines (lignes du lundi au
     * dimanche). Chaque ligne mène à sa semaine dans le planning.
     *
     * @return list<array<string, mixed>>
     */
    private function calendrier(string $langue, \DateTimeImmutable $mois, \DateTimeImmutable $lundiChoisi, \DateTimeImmutable $aujourdhui, CreneauRepository $creneaux): array
    {
        $debut = $mois->modify('monday this week');
        $fin = $mois->modify('last day of this month')->modify('sunday this week')->modify('+1 day');
        $libres = $creneaux->compterLibresParJour($langue, $debut, $fin);

        $semaines = [];
        for ($lundi = $debut; $lundi < $fin; $lundi = $lundi->modify('+7 days')) {
            $jours = [];
            $total = 0;
            for ($i = 0; $i < 7; ++$i) {
                $d = $lundi->modify("+$i days");
                $n = $libres[$d->format('Y-m-d')] ?? 0;
                $total += $n;
                $jours[] = [
                    'numero' => $d->format('j'),
                    'dansLeMois' => $d->format('Y-m') === $mois->format('Y-m'),
                    'aujourdhui' => $d == $aujourdhui,
                    'libres' => $n,
                ];
            }
            $semaines[] = [
                'lundi' => $lundi->format('Y-m-d'),
                'libelle' => $this->libelleSemaine($lundi, $lundi->modify('+5 days')),
                'choisie' => $lundi == $lundiChoisi,
                'passee' => $lundi->modify('+6 days') < $aujourdhui,
                'libres' => $total,
                'jours' => $jours,
            ];
        }

        return $semaines;
    }

    /** Ex. : « Semaine du lundi 16 au samedi 21 novembre 2026 ». */
    private function libelleSemaine(\DateTimeImmutable $lundi, \DateTimeImmutable $samedi): string
    {
        $jour = fn (\DateTimeImmutable $d) => '1' === $d->format('j') ? '1er' : $d->format('j');
        $mois = fn (\DateTimeImmutable $d) => self::MOIS[(int) $d->format('n')];

        if ($lundi->format('Y-m') === $samedi->format('Y-m')) {
            $debut = $jour($lundi);
        } elseif ($lundi->format('Y') === $samedi->format('Y')) {
            $debut = $jour($lundi).' '.$mois($lundi);
        } else {
            $debut = $jour($lundi).' '.$mois($lundi).' '.$lundi->format('Y');
        }

        return sprintf('Semaine du lundi %s au samedi %s %s %s', $debut, $jour($samedi), $mois($samedi), $samedi->format('Y'));
    }

    /** Ex. : « mardi 15 décembre 2026 ». */
    private function dateLongue(\DateTimeInterface $d): string
    {
        $jour = '1' === $d->format('j') ? '1er' : $d->format('j');

        return sprintf('%s %s %s %s', self::JOURS[(int) $d->format('N')], $jour, self::MOIS[(int) $d->format('n')], $d->format('Y'));
    }

    /** Mail de confirmation ; un souci d'envoi ne doit pas annuler la réservation. */
    private function envoyerConfirmation(Creneau $creneau, MailerInterface $mailer, LoggerInterface $logger): void
    {
        $langueNom = Creneau::LANGUES[$creneau->getLangue()];

        $email = (new TemplatedEmail())
            ->from(new Address(self::MAIL_EXPEDITEUR, 'Oraux de langues'))
            ->to(new Address($creneau->getEtudiantEmail(), $creneau->getEtudiantNomComplet()))
            ->subject(sprintf('Confirmation de votre oral %s – %s à %s',
                'Anglais' === $langueNom ? 'd\'anglais' : 'de '.mb_strtolower($langueNom),
                $creneau->getDebut()->format('d/m'),
                $creneau->getDebut()->format('H:i'),
            ))
            ->htmlTemplate('emails/confirmation_reservation.html.twig')
            ->context([
                'creneau' => $creneau,
                'langueNom' => $langueNom,
                'dateLibelle' => $this->dateLongue($creneau->getDebut()),
            ]);

        try {
            $mailer->send($email);
        } catch (TransportExceptionInterface $e) {
            $logger->error('Mail de confirmation non envoyé', ['creneau' => $creneau->getId(), 'erreur' => $e->getMessage()]);
        }
    }
}
