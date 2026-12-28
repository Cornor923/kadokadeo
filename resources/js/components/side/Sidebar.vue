<script setup>
import { t } from '@/i18n'

const clanStore = useClanStore()
// the menu: each link with its icon (gear: the cog of the Kalendrier)
const menu = [
  { label: t('side.news'), to: '/', icon: 'bg-[url(/gfx/menuIconNews.gif)] bg-[position:0_2px]', disabled: true },
  { label: t('side.my_scores'), to: { name: 'profile.index.scores' }, icon: 'bg-[url(/gfx/menuIconScores.gif)] bg-[position:-2px_3px]' },
  { label: t('site_records.title'), to: { name: 'site-records' }, icon: 'bg-[url(/gfx/iconKingPiou.png)] bg-[position:-2px_-1px] bg-size-[auto_22px]' },
  { label: t('titles.preferences'), to: { name: 'account' }, gear: true },
  { label: t('side.discord'), href: 'https://discord.gg/cqasFsD', icon: 'bg-[url(/gfx/menuIconForum.gif)] bg-[position:0_1px]' },
  { label: t('side.help'), to: { name: 'help' }, icon: 'bg-[url(/gfx/menuIconHelp.gif)] bg-[position:-3px_0]' },
]
const menuLinkClasses = 'relative my-px block w-full bg-no-repeat pl-6.25 hover:pl-6.75 hover:no-underline'
</script>

<template>
  <aside class="z-10">
    <KadoSideBox :title="$t('common.menu')" color="green" as="nav">
      <ul class="m-1.25 text-[1.5em]">
        <li v-for="item in menu" :key="item.label" :class="{ grayscale: item.disabled }">
          <a v-if="item.href"
             :href="item.href"
             :title="item.label"
             :class="[menuLinkClasses, item.icon]"
             target="_blank"
             rel="noopener noreferrer">{{ item.label }}</a>
          <RouterLink v-else
                      :to="item.to"
                      :title="item.label"
                      :class="[menuLinkClasses, item.icon]">
            <NavGear v-if="item.gear" class="absolute top-1/2 left-0.5 -translate-y-1/2 text-kado-orange-500" />{{ item.label }}</RouterLink>
        </li>
      </ul>
    </KadoSideBox>
    <!-- the clans turned off in the admin: the boxes greyed, without their rankings -->
    <KadoSideBox :title="$t('side.top_war')" color="blue" :class="{ grayscale: !clanStore.enabled }">
      <ul v-if="!clanStore.enabled" class="m-1.25">
        <li class="text-center italic">{{ $t('side.coming_soon') }}</li>
      </ul>
      <ul v-else class="m-1.25">
        <li v-for="clan in clanStore.top" :key="clan.id" class="flex justify-between gap-1">
          <RouterLink :to="{ name: 'clans.show', params: { id: clan.id } }" class="truncate">{{ clan.rank }}. {{ clan.name }}</RouterLink>
          <Number :value="clan.war_score" color="orange" />
        </li>
        <li v-if="!clanStore.top.length" class="text-center italic">{{ $t('side.no_clan') }}</li>
        <li class="text-center mt-1">
          <RouterLink :to="{ name: 'clans.index', query: { tab: 'war' } }">{{ $t('side.war_ranking') }}</RouterLink>
        </li>
      </ul>
    </KadoSideBox>
    <KadoSideBox :title="$t('side.top_missions')" color="violet" :class="{ grayscale: !clanStore.enabled }">
      <ul v-if="!clanStore.enabled" class="m-1.25">
        <li class="text-center italic">{{ $t('side.coming_soon') }}</li>
      </ul>
      <ul v-else class="m-1.25">
        <li v-for="clan in clanStore.topMissions" :key="clan.id" class="flex justify-between gap-1">
          <RouterLink :to="{ name: 'clans.show', params: { id: clan.id } }" class="truncate">{{ clan.rank }}. {{ clan.name }}</RouterLink>
          <Number :value="clan.mission_score" color="violet" />
        </li>
        <li v-if="!clanStore.topMissions.length" class="text-center italic">{{ $t('side.no_clan') }}</li>
        <li class="text-center mt-1">
          <RouterLink :to="{ name: 'clans.index', query: { tab: 'missions' } }">{{ $t('side.missions_ranking') }}</RouterLink>
        </li>
      </ul>
    </KadoSideBox>
  </aside>
</template>
