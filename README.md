# Secure File API

Yleiskäyttöinen PHP-komponentti tiedostojen turvalliseen vastaanottamiseen ulkoisilta integraatioilta, kuten tekoälypalveluilta.

## Ominaisuudet

- Lähettäjäkohtaiset Bearer API -avaimet; palvelimella säilytetään vain SHA-256-tiivisteet.
- Vain `POST /api/v1/files` -vastaanottoreitti. Ei julkista tiedostojen haku- tai suoritusreittiä.
- Palvelimella tunnistettu MIME-tyyppi, koko- ja lähetysnopeusrajat.
- Satunnaiset palvelintiedostonimet ja tallennus web-juuren ulkopuolelle.
- JSON-vastaukset, auditointiloki ja OpenAPI 3.1 -kuvaus.
- Ei pakollisia Composer-riippuvuuksia.

## Vaatimukset

PHP 8.2+ (suositus 8.3+), `fileinfo`- ja `json`-laajennukset, HTTPS ja erillinen kirjoitettava tallennushakemisto.

## Asennus

1. Aseta web-palvelimen dokumenttijuureksi vain repositorion `public/`-hakemisto.
2. Kopioi `config/config.example.php` palvelimen suojattuun sijaintiin, esimerkiksi `/etc/secure-file-api/config.php`.
3. Aseta ympäristömuuttuja `SECURE_FILE_API_CONFIG` osoittamaan asetustiedostoon.
4. Aseta asetuksen `storage_path` arvoksi web-juuren ulkopuolinen hakemisto, esimerkiksi `/var/lib/secure-file-api`, ja anna PHP:lle kirjoitusoikeus.
5. Luo avain komennolla `php bin/generate-key.php`. Lisää tulostettu SHA-256-tiiviste asetustiedoston `api_keys`-listaan ja anna raakamuotoinen avain vain kyseiselle integraatiolle.
6. Ota HTTPS käyttöön. Aseta PHP:n `upload_max_filesize` ja `post_max_size` sovelluksen kokorajaa suuremmiksi (multipart-ylipää huomioiden).

Katso tarkempi [palvelinasennusohje](docs/deployment.md).

## ChatGPT-integraatio

Katso [ChatGPT:n käyttöönotto-ohje](docs/chatgpt-action-setup.md). Se kuvaa GPT Action -integraation, Bearer-avaimen turvallisen määrittelyn, OpenAPI-skeeman ja testauksen. GPT Actionien luonti ja muokkaus riippuvat ChatGPT-tilin ja työtilan kulloinkin tarjoamista ominaisuuksista.

## API

`POST /api/v1/files`

- Tunnistautuminen: `Authorization: Bearer <API-avain>`
- Sisältötyyppi: `multipart/form-data`
- Tiedostokenttä: `file` (täsmälleen yksi tiedosto)

Esimerkki:

```sh
curl -X POST https://files.example.com/api/v1/files \\
  -H "Authorization: Bearer YOUR_SECRET_KEY" \\
  -F "file=@report.pdf"
```

Onnistuminen palauttaa HTTP 201 ja tiedoston tunnisteen, alkuperäisen nimen, MIME-tyypin, koon ja vastaanottoajan. Palvelimen tallennuspolkua tai latausosoitetta ei palauteta.

Tilakoodit: 400 virheellinen pyyntö, 401 puuttuva/virheellinen avain, 403 puuttuva oikeus, 404 tuntematon reitti, 405 väärä HTTP-metodi, 413 liian suuri tiedosto, 415 kielletty tyyppi, 429 nopeusrajan ylitys ja 500 palvelinvirhe.

## API-avainten hallinta

Luo jokaiselle integraatiolle oma avain. Asetuksiin tallennetaan vain avaimen SHA-256-tiiviste, tunniste ja oikeudet. Avaimen raakamuoto näytetään luontihetkellä vain kerran. Avaimen mitätöinti tehdään poistamalla vastaava tietue asetuksista.

Tunnistautuminen on erotettu vastaanottologiikasta, jotta myöhemmin voidaan lisätä esimerkiksi HMAC- tai OAuth-menetelmä.

## Vastuut tiedostojen vastaanoton jälkeen

Secure File API vastaa **ainoastaan tiedoston vastaanottamisesta ja sen tallentamisesta määritettyyn vastaanottohakemistoon**. Se ei päätä tiedostojen säilytysajasta eikä toteuta vastaanotettujen tiedostojen automaattista poistamista.

Järjestelmä, joka vastaanottaa tiedostoja Secure File API:n kautta, vastaa itse:
- tiedostojen jatkokäsittelystä ja käyttöoikeuksista;
- säilytyksestä ja säilytysajoista;
- varmuuskopioinnista ja palautuksesta;
- tiedostojen poistamisesta ja poistamisen todentamisesta;
- tarvittaessa haittaohjelmatarkistuksesta ennen tiedostojen käyttämistä.

Secure File API:n omat nopeusrajoituksen tilatiedostot ovat teknistä sisäistä tilaa, eivät vastaanotettujen tiedostojen elinkaaren hallintaa.

## Tietoturva

- Älä sijoita tallennushakemistoa dokumenttijuuren alle.
- Älä lisää asetustiedostoa, raakamuotoisia avaimia tai vastaanotettuja tiedostoja Git-repositorioon.
- Rajapinta ei luota asiakkaan ilmoittamaan MIME-tyyppiin tai tiedostonimeen.
- Tiedosto tallennetaan satunnaisella nimellä; alkuperäinen nimi on vain metatiedoissa.
- Tiedostoja ei suoriteta, pureta eikä käsitellä automaattisesti.
- Tämä rajapinta ei yksin takaa tiedoston haitattomuutta. Vastaanottava järjestelmä vastaa riskinarvioinnista ja mahdollisesta haittaohjelmatarkistuksesta.
- Rajapinta ei sisällä julkista latausreittiä.
- Varmista web-palvelimen ja PHP:n pyyntö- ja aikakatkaisurajat.
- HTTPS on pakollinen oletus. Älä luota asiakkaan välittämiin proxy-otsakkeisiin HTTPS:n tunnistamisessa.

## Testit

- Yksikkötestit: `php tests/run.php`
- Päästä päähän -HTTP-testit paikallisella PHP-kehityspalvelimella: `bash tests/integration.sh`

HTTP-integraatiotesti tarkistaa tunnistautumisen, oikeudet, HTTPS-vaatimuksen, reitit, tiedostokoon ja MIME-tyypin rajat, nopeusrajoituksen, tiedoston sisällön, tiedostonimen käsittelyn sekä tallennettujen tiedostojen oikeudet. Testi ei käytä tuotantopalvelinta tai tuotantoavaimia.

GitHub Actions ajaa PHP:n syntaksitarkistukset, yksikkötestit ja HTTP-integraatiotestit PHP-versioilla 8.2, 8.3 ja 8.4. Nämä testit eivät korvaa varsinaisen palvelinympäristön tietoturvatarkastusta.

## Lisenssi

MIT. Katso [LICENSE](LICENSE).
