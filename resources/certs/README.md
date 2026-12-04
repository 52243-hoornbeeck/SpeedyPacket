# Publieke CA-certificaten

`cacert.pem` is de openbare Mozilla-CA-bundel uit de lokaal geïnstalleerde Composer-distributie (composer/ca-bundle). Deze bundel is uitsluitend bedoeld om HTTPS-certificaten van de PDOK Locatieserver te controleren. Er zijn geen privésleutels, gebruikerscertificaten of projectgegevens in opgenomen.

SHA-256 van deze versie: `f1407d974c5ed87d544bd931a278232e13925177e239fca370619aba63c757b4`.

Bronproject: https://github.com/composer/ca-bundle ; CA-bundel: https://curl.se/docs/caextract.html . Vernieuw de bundel via een vertrouwde bron wanneer nodig. Schakel TLS-controle niet uit.
