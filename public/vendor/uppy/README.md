# Uppy

`uppy.min.js` – oficialus Uppy rinkinys, nepakeistas. Projekte nėra nei Node, nei surinkimo žingsnio,
todėl biblioteka laikoma vienu failu ir atiduodama iš savo serverio, ne iš CDN.

- Versija: 6.0.7 (`@uppy/core` 6.3.1, `@uppy/aws-s3` 6.3.1, `@uppy/golden-retriever` 6.0.1)
- Šaltinis: npm paketas `uppy`, failas `dist/uppy.min.js` (https://registry.npmjs.org/uppy/-/uppy-6.0.7.tgz)
- SHA-256: `6135044ddc69caca2f6a7b79fc784a704a665897d53cd52b6f1a4306cb402e35`
- Licencija: MIT, žr. `LICENSE`

Naudojama tik įkėlimo ekrane (`public/js/upload.js`): `Uppy.Uppy`, `Uppy.AwsS3`, `Uppy.GoldenRetriever`.

Atnaujinimas: pakeisti failą nauju iš to paties paketo, čia įrašyti versiją ir SHA-256,
paleisti naršyklės testą (`tests/browser`).
