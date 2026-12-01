const search = document.getElementById("program-search");
const country = document.getElementById("country-filter");
const category = document.getElementById("category-filter");
const sort = document.getElementById("program-sort");
const list = document.getElementById("program-list");
const empty = document.getElementById("program-empty");
const cards = Array.from(list.querySelectorAll(".opportunity-card"));

function filterPrograms() {
    const query = search.value.trim().toLowerCase();
    let visible = 0;

    cards.sort((a, b) => {
        if (sort.value === "country") {
            return a.dataset.country.localeCompare(b.dataset.country);
        }
        if (sort.value === "points") {
            return Number(a.dataset.points) - Number(b.dataset.points);
        }
        return a.dataset.deadline.localeCompare(b.dataset.deadline);
    });

    cards.forEach(card => {
        const matches = card.textContent.toLowerCase().includes(query)
            && (!country.value || card.dataset.country === country.value)
            && (!category.value || card.dataset.category === category.value);

        card.hidden = !matches;
        if (matches) visible++;
        list.insertBefore(card, empty);
    });

    empty.hidden = visible > 0;
}

search.addEventListener("input", filterPrograms);
country.addEventListener("change", filterPrograms);
category.addEventListener("change", filterPrograms);
sort.addEventListener("change", filterPrograms);
filterPrograms();
