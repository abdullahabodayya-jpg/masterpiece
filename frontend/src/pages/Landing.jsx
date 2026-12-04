import { Link } from 'react-router-dom'
import heroArtwork from '../assets/images/landing-hero.jpeg'
import './landing.css'

const stats = [
  ['Creators', '1,200+'],
  ['Verified Editors', '800+'],
  ['Projects', '3,500+'],
  ['Connections', '12,000+'],
]

const steps = [
  ['Share your project', 'Post a brief or browse portfolios.'],
  ['Meet your talent', 'Chat, compare work, invite editors.'],
  ['Create together', 'Track projects, deliver, review.'],
]

const talent = [
  { name: 'Sofia Reyes', initials: 'SR', subtitle: 'YouTube Editor · Madrid', rating: '4.9', projects: 86, price: 120, color: 'orange' },
  { name: 'Omar Haddad', initials: 'OH', subtitle: 'Motion Designer · Amman', rating: '4.8', projects: 54, price: 200, color: 'blue' },
  { name: 'Lena Novak', initials: 'LN', subtitle: 'Short-form Editor · Prague', rating: '5', projects: 112, price: 60, color: 'purple' },
]

export default function Landing() {
  return (
    <div className="landing">
      <section className="landing-hero">
        <div>
          <span className="landing-pill">For creators &amp; creative talent</span>
          <h1>Turn Your Ideas <em>Into Work.</em></h1>
          <p>Connect with creative talent, discover opportunities, and build your creative career.</p>
          <div className="landing-actions">
            <Link className="cta" to="/register">Get Started</Link>
            <a className="landing-secondary" href="#featured-talent">Explore Creators</a>
          </div>
        </div>
        <img className="landing-artwork" src={heroArtwork} width="1536" height="1024" alt="A creator with a camera beside a video editor and editing workspace" />
      </section>

      <dl className="landing-stats" aria-label="Prototype marketplace statistics">
        {stats.map(([label, value]) => (
          <div key={label}><dt>{label}</dt><dd>{value}</dd></div>
        ))}
      </dl>

      <section className="landing-section">
        <h2>How it works</h2>
        <ol className="landing-grid">
          {steps.map(([title, description], index) => (
            <li className="landing-card" key={title}>
              <span className="landing-pill" aria-hidden="true">{index + 1}</span>
              <h3>{title}</h3>
              <p>{description}</p>
            </li>
          ))}
        </ol>
      </section>

      <section className="landing-section" id="featured-talent">
        <h2>Featured talent</h2>
        <div className="landing-grid">
          {talent.map(person => (
            <article className={`landing-card talent-card talent-${person.color}`} key={person.name}>
              <div className="talent-thumbnail" aria-hidden="true"><span /></div>
              <div className="talent-identity">
                <span className="talent-avatar" aria-hidden="true">{person.initials}</span>
                <div>
                  <h3>{person.name} <span className="talent-verified">✓ Verified</span></h3>
                  <p>{person.subtitle}</p>
                </div>
              </div>
              <div className="talent-details">
                <p><span className="talent-star" aria-hidden="true">★</span> <span aria-label={person.rating + ' out of 5 stars'}>{person.rating}</span> <small>({person.projects} projects)</small></p>
                <strong>from ${person.price}</strong>
              </div>
              <div className="landing-actions talent-actions">
                <button className="landing-secondary" type="button" disabled title="Portfolio unavailable for sample profiles">View Portfolio</button>
                <button className="cta" type="button" disabled title="Hiring unavailable for sample profiles">Hire</button>
              </div>
            </article>
          ))}
        </div>
      </section>

      <section className="landing-quote" aria-label="Community">
        <blockquote>“Found my editor in one afternoon.”</blockquote>
        <p>— Maya Chen, 420K subscribers</p>
        <Link className="cta" to="/register">Join the community</Link>
      </section>
      <footer>© 2026 Frame · Prototype with placeholder data</footer>
    </div>
  )
}
