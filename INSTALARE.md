# MASE – instalare pe management.ase.ro

## 1. Instalarea modulului
1. În WordPress: **Plugins → Add New → Upload Plugin**, alegeți `mase-chatbot.zip`, **Install Now**, apoi **Activate**.
2. Dacă încărcarea este refuzată din cauza mărimii (zip ~10 MB), ridicați temporar `upload_max_filesize` sau dezarhivați fișierul în `wp-content/plugins/mase-chatbot/` prin File Manager (Virtualmin).

## 2. Cheia API (varianta recomandată de Direcția TI&C)
Cheia se setează de IT ca **variabilă de mediu pe server**, cu numele `MASE_ANTHROPIC_KEY`. Modulul o citește automat (prin `getenv`, `$_SERVER` sau `$_ENV`) și o folosește cu prioritate față de orice altă setare. Cheia nu se scrie în cod, în fișiere din site sau pe e-mail.

Pentru IT, în funcție de configurație:
- PHP-FPM: în pool-ul contului site-ului, `env[MASE_ANTHROPIC_KEY] = "sk-ant-..."` (cu `clear_env = no` dacă variabilele nu ajung la PHP), apoi restart PHP-FPM.
- Apache cu mod_php/CGI: `SetEnv MASE_ANTHROPIC_KEY "sk-ant-..."` în configurația virtualhost-ului.

Pagina **MASE** din administrare arată „setată în variabila de mediu a serverului” când cheia este citită corect.

Alternative, doar dacă varianta de mai sus nu este posibilă: `define( 'MASE_API_KEY', 'sk-ant-...' );` în `wp-config.php`, sau câmpul din pagina MASE (stocată în baza de date).

## 3. Prima configurare
În pagina **MASE**:
- **Reindexează acum**: citește toate paginile și articolele publicate (inclusiv paginile Elementor) și le indexează pentru căutare. La paginile Elementor se citește conținutul afișat vizitatorilor, nu copia text din WordPress. Verificarea modificărilor rulează automat o dată pe zi (se rescriu doar paginile schimbate), la fiecare salvare de pagină și la orice modificare a datelor Elementor; în pagina MASE, la „Index conținut”, apar data ultimei verificări și sursa din care a fost citită fiecare pagină de orar / examene.
- **FAQ de bază**: completați informațiile care nu sunt pe site (program secretariat, proceduri). Gol = se folosește `knowledge/faq.md` din modul.
- **Întreabă pe MASE**: test rapid, cu răspuns afișat în pagină.
- **Buton de deschidere**: mascota MASE cu bulă de text (implicit) sau buton rotund; textul bulei se editează în setări. Mascota se ascunde cât timp chatul este deschis. Vizitatorul o poate ascunde cu X (rămâne o săgeată la marginea ecranului, cu care o readuce); alegerea se păstrează pe durata vizitei.
- **Răspunsuri rapide** (zero cost, fără apel la model). Gol = se folosește `knowledge/raspunsuri-rapide.md`. Sintaxă:
  - `# Titlu`, apoi `chei: cuvânt1, cuvânt2`, opțional `sursa: URL` (pagina de pe site; dacă se schimbă, răspunsul apare la „De verificat”), apoi textul răspunsului (Markdown).
  - `> Opțiune 1 > Opțiune 2 | răspuns final` – pași ghidați cu butoane (unul pe linie).
  - `>> URL | Prefix` – pașii se generează automat din pagina indicată (fiecare titlu de secțiune devine un pas, fiecare document de sub el un buton) și se reîmprospătează la fiecare salvare a paginii și la reindexare. Prefixul poate lipsi (`>> URL |`). Opțional `| sem 1` sau `| sem 2` la final: linia se folosește doar în semestrul respectiv (semestrul II = 10 februarie – 31 august).
  - `actual: text` – confirmarea afișată când documentele paginii sunt din anul universitar curent (ex. „Orarul pentru semestrul {semestru}, anul universitar {an_curent}, este publicat pe site{data}.”).
  - `vechi: text` – mesajul afișat când documentele paginii sunt din anul universitar trecut. Anul se citește din pagină („Anul universitar 2026/2027”) sau din „Ultima actualizare: 23 mai 2026”; variabile: `{an}`, `{an_curent}`, `{data}`. Dacă anul nu reiese din pagină, vizitatorul este rugat să verifice anul în document. Starea se vede în pagina MASE, la „Index conținut”.
  - Etichetele lungi (peste 18 caractere) apar pe butoane ca abrevieri (ex. „Managementul afacerilor prin proiecte” → „MAP”); numele complet apare ca mesaj după apăsare. Abrevierea se poate forța cu `[MAP]` la finalul etichetei.

## 4. Pe serverul ASE (mod_security)
Direcția TI&C a adăugat excepții WAF pentru pagina de administrare MASE (`/wp-admin/admin.php?page=mase`) și pentru `POST /wp-json/mase/v1/chat`. Dacă reapar erori 403 pe aceste rute după actualizări ale regulilor, semnalați-le la TI&C.

Serverul trebuie să permită conexiuni HTTPS către `api.anthropic.com` (la fel cum permite deja UpdraftPlus și WP Mail SMTP).

## 5. Costuri și limite
- Model implicit: Claude Haiku 5.5 (sub 0,1 cenți per întrebare). Căutarea web de rezervă costă 1 cent per căutare și se poate dezactiva.
- Limită: 20 de mesaje pe minut per vizitator (configurabil).
- Pagina MASE arată numărul de întrebări din ultimele 30 de zile și costul estimat.

## 5b. Limba engleză
- Pe paginile în limba engleză ale site-ului (cele marcate ca atare de Polylang), fereastra MASE apare automat în engleză: subtitlu, mesaj de întâmpinare, subiecte, butoane. Textele se pot schimba în pagina MASE, la „Limba engleză”.
- Răspunsurile rapide au o variantă în engleză (`knowledge/quick-answers-en.md`), cu aceleași subiecte ca în română și cu linkuri către paginile englezești. Orarul și programarea examenelor se iau din paginile în limba engleză (`>> URL | Prefix`), la fel ca în română.
- Limba răspunsului este cea în care scrie vizitatorul; dacă nu reiese din mesaj (de exemplu un singur cuvânt, „erasmus”), se folosește limba paginii.
- Bifa „Engleză automată” din pagina MASE oprește totul: MASE rămâne doar în română.
- Când se schimbă un răspuns rapid în română, trebuie schimbat și cel în engleză.

## 6. Actualizări
- **Automat (recomandat):** scrieți la „Actualizări” depozitul GitHub al modulului (`owner/mase-chatbot`) și lăsați bifat „Actualizare automată”. WordPress verifică de două ori pe zi și instalează singur versiunile noi; setările, cheia și indexul rămân neschimbate. În pagina MASE, la „Versiune modul”, apare starea, iar butonul „Actualizează acum” instalează imediat o versiune nouă. „Caută actualizări” forțează verificarea.
- **Cum apare o versiune nouă:** orice modificare trimisă în depozit cu numărul de versiune crescut este testată automat (sintaxă PHP, salvare de pagini, orar și examene) și publicată ca versiune; dacă un test eșuează, nu se publică nimic și site-ul rămâne pe versiunea curentă.
- **Manual, din zip:** Plugins → Add New → Upload Plugin → alegeți zip-ul → WordPress întreabă „Replace current with uploaded” → confirmați. Nici așa nu se pierd setările. Nu ștergeți modulul înainte de a încărca zip-ul nou.

## 7. Dezinstalare
Dezactivarea oprește widgetul și actualizarea zilnică. Ștergerea modulului păstrează setările, cheia, indexul și jurnalul, ca o reinstalare să nu ceară reconfigurare; bifați „Șterge și setările…” în pagina MASE dacă vreți ștergerea completă.
