<div class="field-row">
    <div class="field"><label for="warm-start">Emails on day 1</label><input id="warm-start" type="number" min="1" value="50"></div>
    <div class="field"><label for="warm-target">Emails a day you want to reach</label><input id="warm-target" type="number" min="1" value="5000"></div>
    <div class="field"><label for="warm-growth">Increase each day (%)</label><input id="warm-growth" type="number" min="5" max="100" value="30"></div>
</div>
<div class="tool-result" aria-live="polite">
    <div><strong id="warm-days"></strong>days to reach it</div>
    <div><strong id="warm-total"></strong>emails sent by then</div>
</div>
<div class="table-scroll" style="max-height:360px;overflow-y:auto"><table class="plain-table"><thead><tr><th>Day</th><th>Emails that day</th><th>Total so far</th></tr></thead><tbody id="warm-rows"></tbody></table></div>
<p style="font-size:13.5px;color:var(--muted);line-height:1.55">This is a planning guide, not a promise. Inbox providers do not publish exact limits. If your sending service gives you its own schedule, follow that.</p>
