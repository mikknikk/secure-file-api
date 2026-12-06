# ChatGPT:n käyttöönotto Secure File API:n lähettäjänä

Tämä ohje yhdistää ChatGPT:n GPT Actionin Secure File API -vastaanottorajapintaan. GPT Action on ulkoinen HTTP-integraatio: se lähettää tiedoston palvelimelle HTTPS-pyynnöllä ja tunnistautuu omalla API-avaimellaan.

> **Huomio saatavuudesta:** GPT:iden luonti, muokkaus ja Actions-toiminnot riippuvat ChatGPT-tilistä ja työtilasta. OpenAI voi muuttaa saatavuutta. Jos GPT-editorissa ei ole Actions-osiota tai uuden GPT:n luonti ei ole tilillä käytettävissä, tätä käyttöönottoa ei voi tehdä kyseisellä tilillä tällä tavalla. Älä yritä kiertää rajoitusta jakamalla API-avainta tavallisessa keskustelussa.

## 1. Varmista, että vastaanottopalvelin on valmis

Ennen ChatGPT-asetuksia:
1. Asenna Secure File API palvelimelle [palvelinasennusohjeen](deployment.md) mukaan.
2. Varmista, että rajapinta toimii julkisella HTTPS-osoitteella, esimerkiksi `https://files.example.com`.
3. Luo integraatiolle oma API-avain komennolla `php bin/generate-key.php`.
4. Lisää avaimen SHA-256-tiiviste palvelimen asetusten `api_keys`-listaan:
   - yksilöllinen `id`, esimerkiksi `chatgpt-upload`;
   - `permissions` sisältää vain `files:write`;
   - `enabled` on `true`.
5. Tallenna raakamuotoinen avain turvallisesti. Sitä ei voi palauttaa palvelimelta.

Älä käytä samaa avainta muissa integraatioissa. Jos avain paljastuu, poista sen tiiviste palvelimen asetuksista ja luo uusi.

## 2. Valmistele OpenAPI-skeema

Avaa repositorion `openapi.yaml` ja vaihda `servers.url`-arvoksi oman asennetun palvelimesi HTTPS-osoite. Esimerkiksi:

```yaml
servers:
  - url: https://files.example.com
```

Älä lisää URL-osoitteeseen tiedostokohtaista polkua; reitti `/api/v1/files` on määritelty skeemassa.

GPT Action tarvitsee OpenAPI-skeeman. Voit:
- liittää tiedoston sisällön GPT-editorin skeemakenttään; tai
- julkaista skeeman HTTPS-osoitteessa ja tuoda sen editoriin URL-osoitteella, jos palvelu sallii tämän.

Älä julkaise skeemaan API-avainta. Skeemassa on vain palvelimen osoite ja rajapinnan kuvaus.

## 3. Luo tai muokkaa GPT:tä

GPT Actionien käyttöönotto tapahtuu ChatGPT:n verkkoversiossa, ei mobiilisovelluksen GPT-editorissa.

1. Avaa ChatGPT selaimessa.
2. Avaa GPT-editori, jos tililläsi on oikeus luoda tai muokata GPT:tä.
3. Luo uusi GPT tai avaa muokattavaksi olemassa oleva GPT.
4. Siirry **Actions**-osioon ja valitse uuden toiminnon luonti.
5. Lisää edellä valmisteltu OpenAPI-skeema.
6. Tarkista, että editori tunnistaa toiminnon `uploadFile` ja reitin `POST /api/v1/files`.

Jos työtila rajoittaa ulkoisia toimintoverkkotunnuksia, ylläpitäjän on sallittava oman API-palvelimesi verkkotunnus. Toiminto ei voi suorittua, jos työtilan käytäntö estää sen.

## 4. Määritä tunnistautuminen

Valitse toiminnon Authentication-asetukseksi:
- tyyppi: **API Key**;
- Auth Type: **Bearer**;
- API Key: palvelimella luotu raakamuotoinen avain.

Tallenna avain editorin tunnistautumisasetukseen. Älä kirjoita sitä:
- GPT:n Instructions-kenttään;
- OpenAPI-skeemaan;
- keskustelun viesteihin;
- esimerkkipromptiin;
- GitHub-repositorioon tai muuhun julkiseen tiedostoon.

Bearer-asetus lisää pyyntöön otsakkeen `Authorization: Bearer <avain>`. Secure File API vertaa avaimen tiivistettä palvelimen asetuksiin.

## 5. Tarkista toiminnon turvallisuusasetukset

OpenAPI-skeemassa toiminnolle on asetettu `x-openai-isConsequential: true`. Tiedoston lähettäminen on ulkoiseen järjestelmään tehtävä muutos, joten käyttäjän vahvistusta ei pidä poistaa käytöstä.

Pidä toiminnon vahvistus käytössä. Älä valitse asetusta, joka sallii lähetykset aina ilman käyttäjän hyväksyntää, jos editori tarjoaa tällaisen vaihtoehdon.

Varmista myös, että:
- GPT:llä on käytössä vain tarpeelliset toiminnot;
- tiedostoja lähetetään vain käyttäjän pyynnöstä ja oikeaan vastaanottopalvelimeen;
- käyttäjälle kerrotaan, että tiedoston sisältö välitetään ulkoiselle palvelimelle;
- GPT:n jakaminen on rajattu tarkoitettuun käyttäjäryhmään.

Jos GPT julkaistaan julkisesti, tarkista OpenAI:n vaatimus tietosuojakäytäntöä koskevasta URL-osoitteesta ja julkaisemisen muista ehdoista.

## 6. Lisää GPT:n ohjeisiin lähettämisen toimintatapa

Voit käyttää seuraavaa tekstiä GPT:n Instructions-kentän osana:

```text
Kun käyttäjä pyytää lähettämään tiedoston Secure File API:n kautta:
- käytä uploadFile-toimintoa;
- lähetä täsmälleen käyttäjän tarkoittama tiedosto yhtenä file-kentän tiedostona;
- älä lähetä tiedostoa ilman käyttäjän nimenomaista pyyntöä;
- älä väitä lähetyksen onnistuneen ennen kuin API on palauttanut onnistuneen vastauksen;
- kerro onnistumisen jälkeen vastaanotetun tiedoston tunniste;
- jos API palauttaa virheen, kerro virheestä äläkä väitä tiedoston tulleen vastaanotetuksi;
- älä koskaan pyydä käyttäjää kirjoittamaan API-avainta keskusteluun.
```

GPT:n on saatava tiedosto käyttöönsä keskustelussa tai muulla tuetulla tavalla. Action ei voi lähettää tiedostoa, jota ChatGPT ei ole saanut tai johon sillä ei ole pääsyä.

## 7. Testaa ennen käyttöönottoa

Käytä GPT-editorin Preview-/esikatselutilaa.

1. Pyydä GPT:tä lähettämään harmiton pieni testitiedosto.
2. Hyväksy toiminnon suoritus, kun ChatGPT pyytää vahvistusta.
3. Tarkista, että API palauttaa HTTP 201 ja tiedoston tunnisteen.
4. Tarkista vastaanottopalvelimelta, että tiedosto ja sen metatiedot syntyivät oikeaan tallennushakemistoon.
5. Testaa myös väärällä tai poistetulla avaimella: palvelimen pitää palauttaa HTTP 401.
6. Tarkista palvelimen lokit. Niissä ei saa näkyä raakamuotoista API-avainta eikä tiedoston sisältöä.

Älä testaa oikeilla luottamuksellisilla tiedostoilla ennen kuin olet varmistanut, kenellä on pääsy GPT:hen ja vastaanottavaan järjestelmään.

## 8. Tiedoston vastaanoton jälkeinen vastuu

Secure File API vastaa vain tiedoston vastaanottamisesta ja tallentamisesta. GPT Actionin onnistunut vastaus tarkoittaa, että rajapinta vastaanotti tiedoston; se ei tarkoita, että tiedosto olisi käsitelty tai hyväksytty vastaanottavan järjestelmän liiketoimintalogiikassa.

**Vastaanottava järjestelmä vastaa itse** tiedoston jatkokäsittelystä, käyttöoikeuksista, säilytyksestä, varmuuskopioinnista, palautuksesta, haittaohjelmatarkistuksesta ja poistamisesta.

## Vianmääritys

| Havainto | Tarkista |
|---|---|
| GPT-editori ei tarjoa Actions-osiota | Tilin ja työtilan GPT-/Actions-saatavuus ja käyttöoikeudet |
| Skeema ei kelpaa | YAML-syntaksi, HTTPS-palvelinosoite ja OpenAPI-version tuki |
| HTTP 401 | Bearer-avaimen oikeellisuus ja palvelimen SHA-256-tiiviste |
| HTTP 403 | Avaimen `files:write`-oikeus |
| HTTP 400 | Lähetetäänkö yksi tiedosto `file`-kentässä multipart-muodossa |
| HTTP 413 | Secure File API:n, PHP:n ja web-palvelimen kokorajat |
| HTTP 415 | Palvelimen sallittujen MIME-tyyppien luettelo |
| HTTP 429 | Lähettäjäkohtainen nopeusraja |
| HTTP 500 | Palvelimen asetustiedosto, hakemisto-oikeudet ja PHP-/web-palvelinlokit |

## OpenAI:n ohjeet

- [GPT Actions -toimintojen määrittäminen](https://help.openai.com/en/articles/9442513-configuring-actions-in-gpts)
- [GPT:iden luominen ja muokkaaminen](https://help.openai.com/en/articles/8554397-creating-and-editing-gpts)

OpenAI:n käyttöliittymä, tilauskohtaiset oikeudet ja ominaisuuksien saatavuus voivat muuttua. Tarkista ajantasaiset ehdot yllä olevista ohjeista.
