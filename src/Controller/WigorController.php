<?php
// src/Controller/WigorController.php
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Component\DomCrawler\Crawler;

class WigorController extends AbstractController
{
    private HttpClientInterface $client;

    public function __construct(HttpClientInterface $client)
    {
        $this->client = $client;
    }

    /**
     * @Route("/api/wigor", name="api_wigor")
     */
    public function fetch(Request $request): JsonResponse
    {
        $username = $request->query->get('username');
        if (!$username) {
            return new JsonResponse(['error' => 'Missing username'], 400);
        }

        $date = date('d/m/Y');
        $url = "https://ws-edt-cd.wigorservices.net/WebPsDyn.aspx?action=posEDTLMS&serverID=C&Tel={$username}&date={$date}&hashURL=627C7B45C59A97FCE2DF8532D4D28B24D6B9E006444DC2BA57CC664186A7B87A13B082C90F093381798BD074EE1586A6254DF7FF5859A91F8C0883EFD106E7B3";

        try {
            $response = $this->client->request('GET', $url);
            $html = $response->getContent();

            $crawler = new Crawler($html);

            $events = [];

            // ⚠️ Exemple avec les divs de classe "Case" (à vérifier selon structure réelle du HTML Wigor)
            $crawler->filter('.Case')->each(function (Crawler $node) use (&$events, $date) {
                $text = trim($node->text());

                // Exemple typique : "08:30 - 10:00\nMathématiques\nSalle 101\nM. Dupont"
                $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));

                $event = [
                    'date'       => $date,
                    'start'      => null,
                    'end'        => null,
                    'title'      => null,
                    'room'       => null,
                    'teacher'    => null,
                ];

                if (isset($lines[0]) && preg_match('/(\\d{2}:\\d{2})\\s*-\\s*(\\d{2}:\\d{2})/', $lines[0], $m)) {
                    $event['start'] = $m[1];
                    $event['end'] = $m[2];
                }

                if (isset($lines[1])) {
                    $event['title'] = $lines[1];
                }

                if (isset($lines[2]) && str_starts_with(strtolower($lines[2]), 'salle')) {
                    $event['room'] = $lines[2];
                }

                if (isset($lines[3])) {
                    $event['teacher'] = $lines[3];
                }

                $events[] = $event;
            });

            return new JsonResponse($events);

        } catch (\Exception $e) {
            return new JsonResponse(['error' => 'Failed to fetch Wigor', 'details' => $e->getMessage()], 500);
        }
    }
}
