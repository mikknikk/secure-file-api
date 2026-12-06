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

### Web-palvelimen reititys

Apache-asennuksessa ota `mod_rewrite` käyttöön ja salli `.htaccess`-tiedoston asetukset. Repositoriossa oleva `public/.htaccess` ohjaa tuntemattomat polut `index.php`:lle.

Nginx-asennuksessa käytä vastaavaa PHP-front controller -reititystä. Esimerkiksi palvelimen `location /` -lohkossa:

```nginx
try_files $uri $uri/ /index.php?$query_string;
```

Varmista, että vain `public/` on dokumenttijuuri ja että PHP-FPM välittää `SECURE_FILE_API_CONFIG`-ympäristömuuttujan prosessille.

## API

`POST /api/v1/files`

- Tunnistautuminen: `Authorization: Bearer <API-avain>`
- Sisältötyyppi: `multipart/form-data`
- Tiedostokenttä: `file`

Esimerkki:

```sh
curl -X POST https://files.example.com/api/v1/files \
  -H "Authorization: Bearer YOUR_SECRET_KEY" \
  -F "file=@report.pdf"
```

Onnistuminen palauttaa HTTP 201 ja tiedoston tunnisteen, alkuperäisen nimen, MIME-tyypin, koon ja vastaanottoajan. Palvelimen tallennuspolkua tai latausosoitetta ei palauteta.

Tilakoodit: 400 virheellinen pyyntö, 401 puuttuva/virheellinen avain, 403 puuttuva oikeus, 413 liian suuri tiedosto, 415 kielletty tyyppi, 429 nopeusrajan ylitys ja 500 palvelinvirhe.

## API-avainten hallinta

Luo jokaiselle integraatiolle oma avain. Asetuksiin tallennetaan vain avaimen SHA-256-tiiviste, tunniste ja oikeudet. Avaimen raakamuoto näytetään luontihetkellä vain kerran. Avaimen mitätöinti tehdään poistamalla vastaava tietue asetuksista.

Tunnistautuminen on erotettu vastaanottologiikasta, jotta myöhemmin voidaan lisätä esimerkiksi HMAC- tai OAuth-menetelmä.

## Tietoturva

- Älä sijoita tallennushakemistoa dokumenttijuuren alle.
- Älä lisää asetustiedostoa, raakamuotoisia avaimia tai vastaanotettuja tiedostoja Git-repositorioon.
- Rajapinta ei luota asiakkaan ilmoittamaan MIME-tyyppiin tai tiedostonimeen.
- Tiedosto tallennetaan satunnaisella nimellä; alkuperäinen nimi on vain metatiedoissa.
- Tiedostoja ei suoriteta, pureta eikä käsitellä automaattisesti.
- Tämä rajapinta ei yksin takaa tiedoston haitattomuutta. Lisää tarvittaessa erillinen haittaohjelmatarkistus ennen jatkokäsittelyä.
- Rajapinta ei sisällä julkista latausreittiä.
- Varmista web-palvelimen ja PHP:n pyyntö- ja aikakatkaisurajat.
- HTTPS on pakollinen oletus. Älä luota asiakkaan välittämiin proxy-otsakkeisiin HTTPS:n tunnistamisessa.

## Palvelinasennus

Katso [Nginx- ja PHP-FPM-asennusohje](docs/deployment.md). Ohje sisältää yksityisten hakemistojen ja asetusten luomisen, API-avaimen käyttöönoton, HTTPS:n, palvelinrajat sekä oikean palvelimen smoke-testin.

## Testit

- Yksikkötestit: `php tests/run.php`
- Päästä päähän -HTTP-testit paikallisella PHP-kehityspalvelimella: `bash tests/integration.sh`

HTTP-integraatiotesti käynnistää paikallisen palvelimen väliaikaisella asetustiedostolla, lähettää oikean tiedoston, vertaa tallennettua sisältöä alkuperäiseen ja tarkistaa puuttuvan avaimen (401) sekä kielletyn MIME-tyypin (415). Testi ei käytä tuotantopalvelinta tai tuotantoavaimia.

GitHub Actions ajaa PHP:n syntaksitarkistukset, yksikkötestit ja HTTP-integraatiotestit PHP-versioilla 8.2, 8.3 ja 8.4. Nämä testit eivät korvaa varsinaisen palvelinympäristön tietoturvatarkastusta.

## Lisenssi

MIT. Katso [LICENSE](LICENSE).
