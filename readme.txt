=== MASE – Asistentul Facultății de Management ===
Contributors: facultateademanagement
Requires at least: 6.4
Tested up to: 6.8
Requires PHP: 8.1
Stable tag: 1.5.0
License: GPLv2 or later

Chatbot pentru site-ul Facultății de Management (ASE București). Răspunde din conținutul site-ului (indexat zilnic), dintr-un FAQ editabil și, la nevoie, printr-o căutare live limitată la site-urile ASE. Folosește Claude API.

== Instalare ==
1. Plugins → Add New → Upload Plugin → alegeți mase-chatbot.zip → Install Now → Activate.
2. Cheia API: IT o setează ca variabilă de mediu MASE_ANTHROPIC_KEY pe server (alternativ: MASE_API_KEY în wp-config.php sau câmpul din pagina MASE).
3. Apăsați „Reindexează acum”, apoi „Întreabă pe MASE” pentru un test.
4. Butonul MASE apare automat pe toate paginile publice.

== Changelog ==
= 1.5.0 =
* MASE în engleză: pe paginile în limba engleză ale site-ului, fereastra (titlu, întâmpinare, subiecte, butoane) apare în engleză.
* Răspunsuri rapide în engleză, fără cost, pentru aceleași subiecte ca în română, cu linkuri către paginile în limba engleză; orarul și programarea examenelor se iau din paginile englezești.
* Limba răspunsului urmează limba în care scrie vizitatorul: o întrebare în engleză primește răspuns în engleză și pe o pagină în română, și invers.
* Data „ultima actualizare” apare în limba răspunsului (nu mai apare în engleză în răspunsurile în română).
* Corecție: repartizarea pe secretare și interiorul secretarului-șef, după pagina actuală a secretariatului.
* Abrevierile de două litere („ÎD”, „MP”) nu se mai folosesc pe butoane când numele întreg încape.

= 1.4.5 =
* Actualizare automată: cu depozitul GitHub setat, WordPress instalează singur versiunile noi (verifică de două ori pe zi). Nu mai este nevoie de încărcarea arhivei.
* Buton „Actualizează acum” în pagina MASE, pentru instalarea imediată a unei versiuni noi.
* Versiunile se publică automat din depozit, după ce trec testele (sintaxă PHP, salvare de pagini, orar și examene).

= 1.4.4 =
* Reparat: la paginile Elementor, MASE citea copia text din WordPress (post_content), care rămâne în urmă când pagina este modificată altfel decât din editor. Rezultatul era orar vechi și mesajul „orarul nu a fost încă publicat”. Acum se citește conținutul afișat vizitatorilor (pagina redată sau datele Elementor, inclusiv widgetul HTML).
* Verificare zilnică a modificărilor: toate paginile se recitesc o dată pe zi și se rescriu în index doar cele schimbate; pașii de orar și examene se regenerează. Reindexarea completă rămâne ca plasă de siguranță.
* Modificările scrise direct în datele Elementor (import, script, REST) sunt prinse imediat; după orice salvare, pagina se mai verifică o dată într-o cerere separată.
* Confirmare în răspuns când documentele sunt la zi: „Orarul pentru semestrul I, anul universitar 2026/2027, este publicat pe site.” Linie nouă în răspunsurile rapide: `actual: text`.
* „Ultima actualizare” este recunoscută și când data stă înaintea etichetei („25 noiembrie 2026 · Ultima actualizare”).
* După actualizarea modulului, conținutul se recitește singur în fundal.

= 1.4.3 =
* Programarea examenelor: pașii și documentele se generează automat din pagină (nu mai sunt linkuri scrise manual, care rămâneau vechi la republicare).
* Pașii automați funcționează cu orice titlu de secțiune din pagină, nu doar „Anul …”; etichetele butoanelor se scurtează automat.
* Comutare automată pe semestru: „| sem 1” / „| sem 2” la liniile „>>”; din 10 februarie se folosesc paginile semestrului II, din septembrie cele ale semestrului I.
* Verificarea anului documentelor se face pe paginile active în semestrul curent.

= 1.4.2 =
* Răspunsuri rapide extinse pe baza jurnalului (548 de întrebări reale): burse și contestații, serii și grupe, structura anului și vacanțe, carieră, fișe de disciplină, cereri (întrerupere, retragere, reînmatriculare), admitere (locuri, medii, cetățenie), „cine ești / ce faci”, saluturi și mulțumiri; intrare dedicată „Programe de studii”.
* Buton Pornit/Oprit în capul paginii MASE și indicator în bara de administrare; oprit = nu apare pe site și nu răspunde la cereri.
* Potrivirea alege răspunsul cu cea mai specifică cheie (nu primul din listă); limită 14 cuvinte; „scurt: N” pentru răspunsuri care se potrivesc doar cu mesaje foarte scurte.

= 1.4.1 =
* Când „Activ pe site” este debifat, și punctul de acces de chat răspunde cu „în pauză” (nu se mai consumă credit nici la apeluri directe).

= 1.4.0 =
* Export al jurnalului de întrebări în CSV (ultimele 12 luni), din pagina MASE.
* Raport săptămânal pe e-mail: întrebările frecvente, cele ajunse la model (candidate pentru răspunsuri rapide) și cele fără răspuns; buton „Trimite raportul acum”.

= 1.3.9 =
* Setare „Pe pagina principală”: mascota vizibilă, ascunsă în dreapta (doar săgeata) sau dezactivată.

= 1.3.8 =
* Mascota de pe pagină are un X: la apăsare alunecă în afara ecranului și rămâne o săgeată la margine, cu care poate fi readusă. Alegerea se păstrează pe durata vizitei.

= 1.3.7 =
* Pe pagină apare mascota plutind (cu tableta), iar în chat cea în picioare; se poate inversa din setări.

= 1.3.6 =
* Butonul de deschidere este acum mascota MASE cu o bulă de text („Salut! Sunt MASE. Cu ce te pot ajuta?”), ca la ase.ro; textul și stilul (mascotă / buton rotund) se setează din pagina MASE. Mascota dispare cât timp chatul este deschis.

= 1.3.5 =
* Corecție critică: hook-urile save_post / deleted_post trimiteau la metode inexistente (eroare 500 la salvarea oricărei pagini, din 1.2.x). Metodele sunt readăugate, protejate cu try/catch, iar înregistrarea verifică existența lor.

= 1.3.4 =
* Pașii ghidați verifică anul universitar al documentelor: dacă orarul/programarea examenelor sunt din anul trecut, vizitatorul primește avertisment („vechi:” în răspunsurile rapide); dacă anul nu reiese din pagină, este rugat să îl verifice.
* Anul universitar curent este transmis și modelului.
* Reparat: salvarea sau ștergerea unei pagini reindexează pagina (hook-urile lipseau).

= 1.3.3 =
* Linkurile către documente (orar, programarea examenelor) apar ca un card cu buton „Deschide”; linkurile din text au semn de deschidere.

= 1.3.2 =
* Pașii ghidați: butoane uniforme, pe mobil cu abrevieri (ex. MAP, MRU); numele complet apare ca mesaj după apăsare.
* Abreviere explicită cu „[MAP]” la finalul etichetei în răspunsurile rapide.

= 1.3.1 =
* Fără discrepanțe: răspunsurile rapide au pagină-sursă urmărită la actualizare (listă „De verificat” când pagina se schimbă); FAQ doar cu fapte de pe site; căutarea web oprită implicit.

= 1.3.0 =
* Actualizare automată a informațiilor: săptămânal sau zilnic, cu rezervă fără WP-Cron; pașii de orar se generează din paginile site-ului la fiecare actualizare.
* Ecran complet și pe telefoane în landscape; opțiuni lungi pe o coloană.

= 1.2.0 =
* Pași ghidați cu butoane pentru orar (program › an › serie) și programarea examenelor (program › an), cu linkul exact, fără apel la model.

= 1.1.5 =
* Documentația întrebărilor frecvente (29 de subiecte din paginile reale ale site-ului) servită fără cost; FAQ-ul de bază cu datele reale ale facultății.

= 1.1.4 =
* iPhone: fereastra ocupă tot ecranul vizibil și urmărește tastatura (înălțime măsurată din visualViewport).

= 1.1.3 =
* Indexul gol se reconstruiește automat la deschiderea administrării; răspunsurile rapide implicite rămân active dacă setarea este goală; stare vizibilă în pagina MASE.

= 1.1.2 =
* Butoanele de subiecte mai compacte pe telefon, pe un singur rând.

= 1.1.1 =
* Cache-ul de pagini (WP Fastest Cache etc.) și OPcache se golesc automat la actualizare; buton „Golește cache-urile” în pagina MASE.

= 1.1.0 =
* Actualizare din WordPress (Plugins → Update now) din depozitul de versiuni; setările și cheia nu sunt afectate.
* Ștergerea modulului păstrează datele, dacă nu se bifează altfel în setări.

= 1.0.5 =
* Afișare corectă pe telefon: fereastra ocupă exact ecranul vizibil, antetul rămâne accesibil, pagina de sub ea nu se mai derulează.

= 1.0.4 =
* Răspunsuri rapide servite fără apel la model (orar, secretariat, admitere, cazare, pagina personală), editabile în setări.
* Indexul păstrează linkurile butoanelor și documentelor din pagini.

= 1.0.3 =
* Apelurile către Anthropic trec prin biblioteca HTTP a WordPress (certificate și proxy din WordPress), nu prin curl-ul propriu al SDK-ului.

= 1.0.2 =
* Pagina de administrare arată o amprentă mascată a cheii citite de PHP, pentru comparație cu consola.

= 1.0.1 =
* Pagina de administrare arată dacă serverul ajunge la api.anthropic.com și ultima eroare API.
* Cheia API se citește întâi din variabila de mediu MASE_ANTHROPIC_KEY (recomandarea Direcției TI&C), apoi din MASE_API_KEY, apoi din setări.

= 1.0.0 =
* Prima versiune.
