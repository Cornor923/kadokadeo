<script setup>
import KadoPoints from '@svg/k.svg'

defineProps({
  clan: { type: Object, required: true },
  tournament: { type: Object, default: null },
})

// the presentation written in Markdown, turned into HTML by the server (App\Support\ClanMarkdown: the HTML of the
// players is escaped): the titles take the ones of the site, the lists get back their bullets
const markdownClasses = [
  'break-words [&_p]:mx-2.5 [&_p]:my-2 [&_img]:inline [&_img]:max-w-full',
  '[&_h1]:kado-page-title [&_h1]:mt-4 [&_h1]:mb-3 [&_h1]:text-[2em] [&_h2]:kado-section-title [&_h2]:mt-4 [&_h2]:mb-2',
  '[&_h3]:mt-3 [&_h3]:mb-2 [&_h3]:text-2xl [&_h3]:font-semibold [&_h3]:text-kado-blue-800',
  '[&_ul]:my-2 [&_ul]:ml-4 [&_ul]:list-inside [&_ul]:list-kado',
  '[&_ol]:my-2 [&_ol]:ml-4 [&_ol]:list-inside [&_ol]:list-decimal [&_li]:my-0.5',
  '[&_blockquote]:my-2 [&_blockquote]:border-l-4 [&_blockquote]:border-kado-teal-400 [&_blockquote]:pl-3 [&_blockquote]:italic',
  '[&_hr]:mx-auto [&_hr]:my-3 [&_hr]:w-48 [&_hr]:border-0 [&_hr]:border-t [&_hr]:border-solid [&_hr]:border-kado-blue-700',
  '[&_code]:bg-kado-blue-100 [&_code]:px-1',
]
</script>

<template>
  <div class="space-y-4">

    <!-- sanitized server-side (App\Support\ClanMarkdown) -->
    <div v-if="clan.description_html"
         id="clanPresentation"
         :class="markdownClasses"
         v-html="clan.description_html" />
    <p v-else class="mx-2.5 italic text-kado-blue-800">{{ $t('clan_presentation.welcome', { name: clan.name }) }}</p>

    <ul class="list-inside list-kado ml-4 space-y-1">
      <li v-if="clan.leader">
        {{ $t('clan_presentation.leader') }}
        <img src="/gfx/clan/clanleader.gif" :alt="$t('clan_presentation.leader_alt')" :title="$t('clan_presentation.leader_alt')" />
        <RouterLink :to="{ name: 'profile.show', params: { id: clan.leader.etwin_id } }"><UserName :user="clan.leader" /></RouterLink>
      </li>
      <li>{{ $t('clan_presentation.members', { count: clan.members_count, max: clan.max_members }) }}</li>
      <li>{{ clan.is_recruiting ? $t('clan_presentation.recruiting') : $t('clan_presentation.not_recruiting') }}</li>
    </ul>

    <template v-if="clan.history.length">
      <KadoSectionTitle>{{ $t('common.history') }}</KadoSectionTitle>
      <!-- the closed periods: the rank and the score in each ranking (— when not ranked), the Kado points won -->
      <div class="overflow-x-auto">
        <KadoTable class="w-full text-sm [&_td]:px-2 [&_td]:py-1">
          <thead>
            <tr class="uppercase text-2xs">
              <th class="text-left">{{ $t('clan_presentation.period_column') }}</th>
              <th :title="$t('clan_presentation.war_ranking')">
                <img src="/assets/img/gfx/icons/atk.gif" :alt="$t('clan_presentation.attacks')" class="inline h-5" />
                <img src="/assets/img/gfx/icons/def.gif" :alt="$t('clan_presentation.defenses')" class="inline h-5" />
              </th>
              <th :title="$t('clan_presentation.mission_ranking')">
                <img src="/assets/img/gfx/icons/sgame.gif" :alt="$t('clan_presentation.missions')" class="inline h-5" />
              </th>
              <th class="text-right">{{ $t('clan_presentation.rewards') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(h, index) in clan.history" :key="h.period_id" :class="index % 2 ? 'bg-white' : 'bg-kado-blue-100'">
              <td class="text-left font-bold whitespace-nowrap">{{ $t('clan_presentation.period', { period: h.period_id }) }}</td>
              <td class="whitespace-nowrap">
                <template v-if="h.war_rank">{{ $t('clan_presentation.top', { rank: h.war_rank }) }} (<Number :value="h.war_score" color="orange" />)</template>
                <template v-else>—</template>
              </td>
              <td class="whitespace-nowrap">
                <template v-if="h.mission_rank">{{ $t('clan_presentation.top', { rank: h.mission_rank }) }} (<Number :value="h.mission_score" color="violet" />)</template>
                <template v-else>—</template>
              </td>
              <td class="text-right whitespace-nowrap">
                <template v-if="h.reward > 0"><Number :value="h.reward" color="green" /> <KadoPoints class="inline size-4.25" /></template>
                <template v-else>—</template>
              </td>
            </tr>
          </tbody>
        </KadoTable>
      </div>
    </template>
  </div>
</template>
