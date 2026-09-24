/*
 * Mesin pencarian panduan: MiniSearch (peringkat BM25, toleran salah ketik)
 * dengan pemotong imbuhan Sastrawi. Dipakai oleh browser (search.js) dan
 * oleh tes (tests/run-search-tests.js), jadi hasil keduanya selalu sama.
 */
(function (root) {
  "use strict";

  function createGuideSearch(docs, data, MiniSearch, Stemmer) {
    const stemmer = new Stemmer();
    const stopwords = new Set(data.stopwords);
    const negations = new Set(data.negations);
    const stemCache = new Map();

    function stem(word) {
      if (!stemCache.has(word)) stemCache.set(word, stemmer.stem(word));
      return stemCache.get(word);
    }

    // Kalimat -> daftar kata dasar. "gak ada" -> "tidak_ada", "mengisi" -> "isi".
    function tokenize(text) {
      const words = String(text)
        .toLowerCase()
        .normalize("NFKD")
        .replace(/[^a-z0-9\s]/g, " ")
        .split(/\s+/)
        .flatMap((word) => (data.synonyms[word] ?? word).split(" "))
        .filter(Boolean);

      const terms = [];
      for (let i = 0; i < words.length; i += 1) {
        const word = words[i];
        if (negations.has(word)) {
          const next = words[i + 1];
          if (next && !stopwords.has(next) || next === "ada") {
            terms.push(`${word}_${stem(next)}`);
            i += 1;
          }
          continue;
        }
        if (stopwords.has(word)) continue;
        const base = stem(word);
        if (base && !stopwords.has(base)) terms.push(base);
      }
      return terms;
    }

    const index = new MiniSearch({
      idField: "id",
      fields: ["title", "questions", "body"],
      storeFields: ["title", "group", "isProblem"],
      tokenize,
      processTerm: (term) => term,
      searchOptions: {
        boost: { title: 2, questions: 3, body: 1 },
        prefix: (term) => term.length >= 4,
        fuzzy: (term) => (term.length >= 5 ? 0.2 : false),
        combineWith: "OR",
        boostDocument: (id, term, stored) => (stored?.isProblem ? 1.1 : 1),
      },
    });

    index.addAll(docs.map((doc) => ({
      ...doc,
      questions: (data.questions[doc.id] ?? []).join(" . "),
    })));

    // Jawaban yang dipatok: kalimat yang (hampir) sama dengan contoh pertanyaan
    // selalu menang, apa pun skor BM25-nya. Mirip "query rules" di Algolia.
    const pinned = Object.entries(data.questions).flatMap(([id, questions]) =>
      questions.map((question) => ({ id, terms: new Set(tokenize(question)) })));

    function similarity(a, b) {
      let shared = 0;
      for (const term of a) if (b.has(term)) shared += 1;
      return shared / (a.size + b.size - shared);
    }

    function pinnedScores(terms) {
      const scores = new Map();
      for (const { id, terms: questionTerms } of pinned) {
        const score = similarity(terms, questionTerms);
        if (score >= 0.75 && score > (scores.get(id) ?? 0)) scores.set(id, score);
      }
      return scores;
    }

    return {
      tokenize,
      search(query, limit = 5) {
        const terms = new Set(tokenize(query));
        if (!terms.size) return [];
        const results = index.search(query);
        if (!results.length) return [];

        const pins = pinnedScores(terms);
        if (pins.size) {
          const top = results[0].score;
          for (const result of results) {
            if (pins.has(result.id)) result.score += top * 2 * pins.get(result.id);
          }
          results.sort((a, b) => b.score - a.score);
        }
        // Buang hasil yang jauh lebih lemah dari hasil teratas.
        const floor = results[0].score * 0.25;
        return results.filter((result) => result.score >= floor).slice(0, limit);
      },
    };
  }

  if (typeof module !== "undefined" && module.exports) module.exports = { createGuideSearch };
  else root.createGuideSearch = createGuideSearch;
})(typeof globalThis !== "undefined" ? globalThis : this);
