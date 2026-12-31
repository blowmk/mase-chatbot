# MASE – Asistentul Facultății de Management

Modul WordPress: chatbot pentru site-ul Facultății de Management (ASE București). Răspunde din conținutul site-ului, cu răspunsuri rapide fără cost pentru întrebările frecvente și cu Claude API pentru rest.

## Cum ajunge o versiune nouă pe site

1. O modificare este trimisă pe ramura `main`, cu numărul de versiune crescut în `mase-chatbot.php` și în `readme.txt`.
2. GitHub rulează testele (`tests/run.sh`): sintaxa PHP, salvarea de pagini, orarul și programarea examenelor citite din paginile Elementor, răspunsurile în română și în engleză.
3. Dacă testele trec, se publică automat versiunea (Release) cu arhiva `mase-chatbot.zip`. Dacă un test eșuează, nu se publică nimic.
4. Site-ul verifică versiunile publicate și WordPress o instalează singur (de două ori pe zi). Din pagina MASE, „Actualizează acum” o instalează imediat.

Setările, cheia API, indexul și jurnalul nu sunt afectate de actualizări. Cheia API nu se află în acest depozit: este variabila de mediu `MASE_ANTHROPIC_KEY`, setată pe server.

## Legarea site-ului de depozit

În WordPress, pagina MASE, la „Actualizări”, se scrie `proprietar/mase-chatbot` și se lasă bifat „Actualizare automată”. Depozitul trebuie să fie public.

## Teste

```bash
bash tests/run.sh
```

Instalare și configurare: vezi `INSTALARE.md`.
