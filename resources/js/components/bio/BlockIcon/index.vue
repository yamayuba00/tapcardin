<script setup>
// Ikon lucide untuk jenis blok bio (`type`), ikon petak grid (`grid`), atau jaringan sosial (`social`).
// Nama yang tidak dikenal jatuh ke ikon tautan umum.
import { computed } from 'vue'
import {
  AtSign, BookOpen, Briefcase, Calendar, Camera, CircleHelp, Clock, ReceiptText, ClipboardList, Facebook, FileText, Gift, Github, Globe, Heart, Heading,
  Image, Images, Instagram, LayoutGrid, LayoutList, Link, Linkedin, Mail, MapPin, MessageCircle, Minus, Music, Music2, Phone, Play,
  Quote, Send, Share2, ShoppingBag, SquareMousePointer, Star, Store, Timer, Twitter, Type, UserPlus, Youtube,
} from 'lucide-vue-next'

const props = defineProps({
  type: { type: String, default: null },
  grid: { type: String, default: null },
  social: { type: String, default: null },
})

const TYPE = {
  heading: Heading, text: Type, button: SquareMousePointer, grid: LayoutGrid, divider: Minus, image: Image, gallery: Images, video: Music,
  map: MapPin, save_contact: UserPlus, contacts: LayoutList, social: Share2, product: ShoppingBag, form: ClipboardList,
  testimonial: Quote, faq: CircleHelp, countdown: Timer, pricing: ReceiptText, hours: Clock,
}
const GRID = {
  link: Link, globe: Globe, 'shopping-bag': ShoppingBag, calendar: Calendar, phone: Phone, mail: Mail, 'map-pin': MapPin,
  'message-circle': MessageCircle, star: Star, gift: Gift, 'book-open': BookOpen, briefcase: Briefcase, camera: Camera, music: Music,
  play: Play, 'file-text': FileText, heart: Heart, store: Store,
}
const SOCIAL = {
  instagram: Instagram, tiktok: Music2, youtube: Youtube, facebook: Facebook, linkedin: Linkedin, x: Twitter, threads: AtSign,
  github: Github, telegram: Send, whatsapp: MessageCircle, email: Mail, website: Globe,
}
const icon = computed(() => (props.type ? TYPE[props.type] : props.grid ? GRID[props.grid] : SOCIAL[props.social]) ?? Link)
</script>

<template>
  <component :is="icon" aria-hidden="true" />
</template>
